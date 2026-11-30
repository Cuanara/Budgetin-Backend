<?php

namespace App\Repositories;

use App\Models\EmailVerificationOtp;
use App\Models\User;
use App\Repositories\Contracts\EmailVerificationRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * @extends BaseRepository<EmailVerificationOtp>
 */
class EmailVerificationRepository extends BaseRepository implements EmailVerificationRepositoryInterface
{
    protected function model(): string
    {
        return EmailVerificationOtp::class;
    }

    public function createOtp(User $user): string
    {
        return $this->generateOtp($user, 'email_verification');
    }

    public function verifyOtp(User $user, string $code): array
    {
        return DB::transaction(function () use ($user, $code): array {
            $otp = $this->queryForUser($user, 'email_verification')
                ->latest('created_at')
                ->lockForUpdate()
                ->first();

            if ($otp === null) {
                return ['not_found', 0];
            }

            if ($otp->isExpired()) {
                $otp->delete();

                return ['expired', 0];
            }

            $maxAttempts = (int) config('otp.max_attempts', 5);

            if ($otp->attempts >= $maxAttempts) {
                $otp->delete();

                return ['too_many_attempts', 0];
            }

            if (! Hash::check($code, $otp->code)) {
                $otp->increment('attempts');
                $remaining = max($maxAttempts - $otp->attempts, 0);

                if ($remaining === 0) {
                    $otp->delete();

                    return ['too_many_attempts', 0];
                }

                return ['invalid', $remaining];
            }

            $user->forceFill(['email_verified_at' => now()])->save();
            $otp->delete();

            return ['ok', 0];
        });
    }

    public function secondsUntilResend(User $user): int
    {
        return $this->getSecondsUntilResend($user, 'email_verification');
    }

    public function createPasswordResetOtp(User $user): string
    {
        return $this->generateOtp($user, 'password_reset');
    }

    public function verifyPasswordResetOtp(User $user, string $code): array
    {
        return DB::transaction(function () use ($user, $code): array {
            $otp = $this->queryForUser($user, 'password_reset')
                ->latest('created_at')
                ->lockForUpdate()
                ->first();

            if ($otp === null) {
                return ['not_found', 0];
            }

            if ($otp->isExpired()) {
                $otp->delete();

                return ['expired', 0];
            }

            $maxAttempts = (int) config('otp.max_attempts', 5);

            if ($otp->attempts >= $maxAttempts) {
                $otp->delete();

                return ['too_many_attempts', 0];
            }

            if (! Hash::check($code, $otp->code)) {
                $otp->increment('attempts');
                $remaining = max($maxAttempts - $otp->attempts, 0);

                if ($remaining === 0) {
                    $otp->delete();

                    return ['too_many_attempts', 0];
                }

                return ['invalid', $remaining];
            }

            return ['ok', 0];
        });
    }

    public function secondsUntilPasswordResetResend(User $user): int
    {
        return $this->getSecondsUntilResend($user, 'password_reset');
    }

    public function deletePasswordResetOtp(User $user): void
    {
        $this->queryForUser($user, 'password_reset')->delete();
    }

    private function generateOtp(User $user, string $type): string
    {
        $length = (int) config('otp.length', 6);
        $expiresIn = (int) config('otp.expires_in', 10);

        $code = str_pad(
            (string) random_int(0, (10 ** $length) - 1),
            $length,
            '0',
            STR_PAD_LEFT
        );

        DB::transaction(function () use ($user, $code, $expiresIn, $type): void {
            $this->queryForUser($user, $type)->delete();

            $this->create([
                'user_id' => $user->id,
                'code' => Hash::make($code),
                'attempts' => 0,
                'expires_at' => now()->addMinutes($expiresIn),
                'type' => $type,
            ]);
        });

        return $code;
    }

    private function getSecondsUntilResend(User $user, string $type): int
    {
        $otp = $this->queryForUser($user, $type)
            ->latest('created_at')
            ->first();

        if ($otp === null) {
            return 0;
        }

        $cooldown = (int) config('otp.resend_cooldown', 60);
        $elapsed = now()->getTimestamp() - $otp->created_at->getTimestamp();

        return max($cooldown - $elapsed, 0);
    }

    /**
     * @return Builder<EmailVerificationOtp>
     */
    private function queryForUser(User $user, string $type): Builder
    {
        return $this->model
            ->newQuery()
            ->where('user_id', $user->id)
            ->where('type', $type);
    }
}
