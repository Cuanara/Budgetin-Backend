<?php

namespace App\Services;

use App\Exceptions\AuthException;
use App\Mail\OtpMail;
use App\Mail\PasswordResetOtpMail;
use App\Models\User;
use App\Repositories\Contracts\AuthRepositoryInterface;
use App\Repositories\Contracts\EmailVerificationRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * @extends BaseService<User>
 *
 * @phpstan-type TokenPair array{
 *     access_token: string,
 *     token_type: string,
 *     expires_in: int,
 *     refresh_token: string,
 *     refresh_expires_at: CarbonInterface
 * }
 * @phpstan-type ClientMeta array{user_agent?: string|null, ip_address?: string|null}
 */
class AuthService extends BaseService
{
    private const REUSE_GRACE_SECONDS = 10;

    protected EmailVerificationRepositoryInterface $emailVerificationRepository;

    public function __construct(
        protected AuthRepositoryInterface $authRepository,
        ?EmailVerificationRepositoryInterface $emailVerificationRepository = null,
    ) {
        parent::__construct($authRepository);

        $this->emailVerificationRepository = $emailVerificationRepository
            ?? app(EmailVerificationRepositoryInterface::class);
    }

    public function register(array $data): User
    {
        /** @var User $user */
        $user = $this->create($data);
        $this->ensureDefaultWallets($user);

        try {
            $this->sendVerificationOtp($user);
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim OTP registrasi: '.$e->getMessage(), [
                'user_id' => $user->id,
                'exception' => $e,
            ]);
        }

        return $user;
    }

    public function verifyEmailOtp(string $email, string $otp): User
    {
        $user = $this->findUnverifiedUser($email);

        [$status, $remaining] = $this->emailVerificationRepository->verifyOtp($user, $otp);

        return match ($status) {
            'ok' => $user->refresh(),
            'expired' => throw new AuthException('Kode OTP sudah kedaluwarsa. Silakan minta kode baru.', 422),
            'too_many_attempts' => throw new AuthException('Terlalu banyak percobaan. Silakan minta kode baru.', 429),
            'invalid' => throw new AuthException("Kode OTP salah. Sisa percobaan: {$remaining}.", 422),
            default => throw new AuthException('Kode OTP tidak ditemukan. Silakan minta kode baru.', 422),
        };
    }

    public function resendEmailOtp(string $email): void
    {
        $user = $this->findUnverifiedUser($email);

        $wait = $this->emailVerificationRepository->secondsUntilResend($user);

        if ($wait > 0) {
            throw new AuthException("Tunggu {$wait} detik sebelum meminta kode baru.", 429);
        }

        $this->sendVerificationOtp($user);
    }

    public function login(array $credentials, bool $remember = true, array $meta = []): ?array
    {
        $user = $this->authRepository->validateEmailCredentials($credentials);

        if ($user === null) {
            return null;
        }

        return $this->issueTokens($user, $remember, $meta);
    }

    /**
     * Memverifikasi credential Google dan mengembalikan payload.
     */
    public function verifyIdToken(string $credential): ?array
    {
        return $this->authRepository->verifyIdToken($credential);
    }

    /**
     * Login menggunakan akun Google.
     */
    public function verifyIdTokenGoogle(string $credential, bool $remember = true, array $meta = []): ?array
    {
        $payload = $this->verifyIdToken($credential);

        if ($payload === null) {
            throw new AuthException('Token Google tidak valid atau sudah kedaluwarsa', 401);
        }

        if (
            empty($payload['email']) ||
            ! filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)
        ) {
            throw new AuthException('Email akun Google belum terverifikasi', 403);
        }

        $user = $this->findOrCreateUser($payload);

        return $this->issueTokens($user, $remember, $meta);
    }

    public function logout(?string $plainRefreshToken = null): bool
    {
        if ($plainRefreshToken !== null && $plainRefreshToken !== '') {
            $this->authRepository->revokeRefreshTokenByPlain($plainRefreshToken);
        }

        $this->authRepository->invalidateAccessToken();

        return true;
    }

    public function refreshToken(string $plainRefreshToken, array $meta = []): array
    {
        [$status, $tokens] = DB::transaction(function () use ($plainRefreshToken, $meta): array {
            $record = $this->authRepository->findRefreshTokenForUpdate($plainRefreshToken);

            if ($record === null) {
                return ['invalid', null];
            }

            if ($record->revoked_at !== null) {
                if ($record->revoked_at->lt(now()->subSeconds(self::REUSE_GRACE_SECONDS))) {
                    $this->authRepository->revokeAllRefreshTokens((string) $record->user_id);

                    return ['reused', null];
                }

                return ['invalid', null];
            }

            if ($record->expires_at->isPast()) {
                return ['expired', null];
            }

            $user = $record->user;

            if ($user === null) {
                $this->authRepository->revokeAllRefreshTokens((string) $record->user_id);

                return ['inactive', null];
            }

            $this->authRepository->revokeRefreshToken($record);

            return ['ok', $this->issueTokens($user, $record->remember, $meta)];
        });

        return match ($status) {
            'ok' => $tokens,
            'inactive' => throw new AuthException('Akun Anda dinonaktifkan', 403),
            default => throw new AuthException('Sesi berakhir, silakan login kembali', 401),
        };
    }

    public function me(): ?User
    {
        $id = Auth::guard('api')->id();

        return $id === null ? null : $this->authRepository->find((string) $id);
    }

    private function findOrCreateUser(array $payload): User
    {
        return DB::transaction(function () use ($payload): User {
            $googleId = (string) $payload['sub'];
            $email = Str::lower((string) $payload['email']);

            $user = $this->authRepository->findByGoogleId($googleId)
                ?? $this->authRepository->findByEmail($email);

            if ($user) {
                $updatedUser = $this->authRepository->updateGoogleData($user, [
                    'google_id' => $googleId,
                    'avatar' => $payload['picture'] ?? $user->avatar,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ]);
                $this->ensureDefaultWallets($updatedUser);

                return $updatedUser;
            }

            $createdUser = $this->authRepository->createGoogleUser([
                'name' => $payload['name'] ?? Str::before($email, '@'),
                'email' => $email,
                'google_id' => $googleId,
                'avatar' => $payload['picture'] ?? null,
                'password' => null,
                'email_verified_at' => now(),
            ]);
            $this->ensureDefaultWallets($createdUser);

            return $createdUser;
        });
    }

    private function ensureDefaultWallets(User $user): void
    {
        $user->wallets()->firstOrCreate(
            ['name' => 'Main Wallet'],
            ['balance' => 0]
        );

        $user->wallets()->firstOrCreate(
            ['name' => 'Wishlist'],
            ['balance' => 0]
        );
    }

    private function issueTokens(User $user, bool $remember, array $meta): array
    {
        $accessToken = $this->authRepository->loginWithUser($user);

        [$refreshToken, $record] = $this->authRepository->createRefreshToken($user, $remember, $meta);

        return [
            'access_token' => $accessToken,
            'token_type' => 'bearer',
            'expires_in' => $this->authRepository->accessTokenTtl() * 60,
            'refresh_token' => $refreshToken,
            'refresh_expires_at' => $record->expires_at,
        ];
    }

    public function clientMeta(Request $request): array
    {
        return [
            'user_agent' => $request->userAgent(),
            'ip_address' => $request->ip(),
        ];
    }

    private function sendVerificationOtp(User $user): void
    {
        $code = $this->emailVerificationRepository->createOtp($user);

        Mail::to($user->email)->send(
            new OtpMail(
                $user->name,
                $code,
                (int) config('otp.expires_in', 10)
            )
        );
    }

    private function findUnverifiedUser(string $email): User
    {
        $user = $this->authRepository->findByEmail(Str::lower($email));

        if ($user === null) {
            throw new AuthException('User tidak ditemukan', 404);
        }

        if ($user->email_verified_at !== null) {
            throw new AuthException('Email sudah terverifikasi', 422);
        }

        return $user;
    }

    public function forgotPassword(string $email): void
    {
        $user = $this->authRepository->findByEmail(Str::lower($email));

        if ($user === null) {
            throw new AuthException('Email tidak terdaftar', 404);
        }

        $code = $this->emailVerificationRepository->createPasswordResetOtp($user);

        Mail::to($user->email)->send(
            new PasswordResetOtpMail(
                $user->name,
                $code,
                (int) config('otp.expires_in', 10)
            )
        );
    }

    public function verifyPasswordResetOtp(string $email, string $otp): string
    {
        $normalizedEmail = Str::lower($email);
        $user = $this->authRepository->findByEmail($normalizedEmail);

        if ($user === null) {
            throw new AuthException('Email tidak terdaftar', 404);
        }

        [$status, $remaining] = $this->emailVerificationRepository->verifyPasswordResetOtp($user, $otp);

        match ($status) {
            'ok' => null,
            'expired' => throw new AuthException('Kode OTP sudah kedaluwarsa. Silakan minta kode baru.', 422),
            'too_many_attempts' => throw new AuthException('Terlalu banyak percobaan. Silakan minta kode baru.', 429),
            'invalid' => throw new AuthException("Kode OTP salah. Sisa percobaan: {$remaining}.", 422),
            default => throw new AuthException('Kode OTP tidak ditemukan. Silakan minta kode baru.', 422),
        };

        $this->emailVerificationRepository->deletePasswordResetOtp($user);

        $plainResetToken = Str::random(64);
        $ttlMinutes = (int) config('otp.expires_in', 10);

        Cache::put(
            $this->passwordResetTokenCacheKey($normalizedEmail),
            hash('sha256', $plainResetToken),
            now()->addMinutes($ttlMinutes)
        );

        return $plainResetToken;
    }

    public function resetPassword(
        string $email,
        ?string $otp,
        string $password,
        ?string $resetToken = null
    ): void {
        $normalizedEmail = Str::lower($email);
        $user = $this->authRepository->findByEmail($normalizedEmail);

        if ($user === null) {
            throw new AuthException('Email tidak terdaftar', 404);
        }

        if ($resetToken !== null && $resetToken !== '') {
            $cacheKey = $this->passwordResetTokenCacheKey($normalizedEmail);
            $storedHash = Cache::get($cacheKey);

            if (! is_string($storedHash) || ! hash_equals($storedHash, hash('sha256', $resetToken))) {
                throw new AuthException('Token reset password tidak valid atau sudah kedaluwarsa. Silakan verifikasi ulang kode OTP.', 422);
            }

            DB::transaction(function () use ($user, $password, $cacheKey): void {
                $user->forceFill([
                    'password' => $password,
                ])->save();

                Cache::forget($cacheKey);
                $this->authRepository->revokeAllRefreshTokens((string) $user->id);
            });

            return;
        }

        if ($otp === null || $otp === '') {
            throw new AuthException('Token reset password atau kode OTP wajib diisi.', 422);
        }

        [$status, $remaining] = DB::transaction(function () use ($user, $otp, $password): array {
            [$status, $remaining] = $this->emailVerificationRepository->verifyPasswordResetOtp($user, $otp);

            if ($status !== 'ok') {
                return [$status, $remaining];
            }

            $user->forceFill([
                'password' => $password,
            ])->save();

            $this->emailVerificationRepository->deletePasswordResetOtp($user);

            $this->authRepository->revokeAllRefreshTokens((string) $user->id);

            return ['ok', 0];
        });

        match ($status) {
            'ok' => null,
            'expired' => throw new AuthException('Kode OTP sudah kedaluwarsa. Silakan minta kode baru.', 422),
            'too_many_attempts' => throw new AuthException('Terlalu banyak percobaan. Silakan minta kode baru.', 429),
            'invalid' => throw new AuthException("Kode OTP salah. Sisa percobaan: {$remaining}.", 422),
            default => throw new AuthException('Kode OTP tidak ditemukan. Silakan minta kode baru.', 422),
        };
    }

    private function passwordResetTokenCacheKey(string $normalizedEmail): string
    {
        return 'password_reset_token:'.hash('sha256', $normalizedEmail);
    }
}
