<?php

namespace App\Repositories\Contracts;

use App\Models\EmailVerificationOtp;
use App\Models\User;

/**
 * @extends BaseRepositoryInterface<EmailVerificationOtp>
 */
interface EmailVerificationRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Membuat OTP verifikasi email.
     */
    public function createOtp(User $user): string;

    /**
     * Memvalidasi OTP verifikasi email.
     *
     * @return array{0: 'ok'|'not_found'|'expired'|'too_many_attempts'|'invalid', 1: int}
     */
    public function verifyOtp(User $user, string $code): array;

    /**
     * Sisa waktu sebelum boleh mengirim ulang OTP verifikasi email.
     */
    public function secondsUntilResend(User $user): int;

    /**
     * Membuat OTP untuk reset password.
     */
    public function createPasswordResetOtp(User $user): string;

    /**
     * Memvalidasi OTP reset password.
     *
     * @return array{0: 'ok'|'not_found'|'expired'|'too_many_attempts'|'invalid', 1: int}
     */
    public function verifyPasswordResetOtp(User $user, string $code): array;

    /**
     * Sisa waktu sebelum boleh meminta OTP reset password baru.
     */
    public function secondsUntilPasswordResetResend(User $user): int;

    /**
     * Menghapus OTP reset password milik user.
     */
    public function deletePasswordResetOtp(User $user): void;
}
