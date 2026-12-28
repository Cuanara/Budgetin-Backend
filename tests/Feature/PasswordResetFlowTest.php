<?php

namespace Tests\Feature;

use App\Mail\PasswordResetOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->user = User::factory()->create([
            'name' => 'Derrel',
            'email' => 'derrel@example.com',
            'password' => 'PasswordLama123!',
            'email_verified_at' => now(),
        ]);
    }

    public function test_verify_reset_otp_rejects_invalid_otp_and_returns_one_time_reset_token(): void
    {
        $this->postJson('/api/forgot-password', [
            'email' => $this->user->email,
        ])->assertStatus(200);

        $otpCode = '';
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$otpCode): bool {
            $otpCode = $mail->code;

            return $mail->hasTo($this->user->email);
        });

        $this->assertMatchesRegularExpression('/^\d{6}$/', $otpCode);

        // OTP salah langsung ditolak 422 di tahap OTP
        $this->postJson('/api/verify-reset-otp', [
            'email' => $this->user->email,
            'otp' => '000000',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // OTP benar mengembalikan reset_token
        $verifyResponse = $this->postJson('/api/verify-reset-otp', [
            'email' => $this->user->email,
            'otp' => $otpCode,
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure(['data' => ['reset_token', 'expires_in']]);

        $resetToken = (string) $verifyResponse->json('data.reset_token');
        $this->assertNotEmpty($resetToken);

        // OTP yang sudah dipakai tidak bisa diverifikasi ulang
        $this->postJson('/api/verify-reset-otp', [
            'email' => $this->user->email,
            'otp' => $otpCode,
        ])->assertStatus(422);

        // Password lemah ditolak 422
        $this->postJson('/api/reset-password', [
            'email' => $this->user->email,
            'reset_token' => $resetToken,
            'password' => 'passwordlemah',
            'password_confirmation' => 'passwordlemah',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Reset token salah ditolak 422
        $this->postJson('/api/reset-password', [
            'email' => $this->user->email,
            'reset_token' => 'token-reset-palsu',
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertStatus(422);

        // Reset token valid berhasil mengganti password
        $this->postJson('/api/reset-password', [
            'email' => $this->user->email,
            'reset_token' => $resetToken,
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->user->refresh();
        $this->assertTrue(Hash::check('PasswordBaru123!', (string) $this->user->password));

        // Reset token hanya sekali pakai
        $this->postJson('/api/reset-password', [
            'email' => $this->user->email,
            'reset_token' => $resetToken,
            'password' => 'PasswordLain123!',
            'password_confirmation' => 'PasswordLain123!',
        ])->assertStatus(422);
    }

    public function test_reset_password_still_supports_direct_otp_for_backward_compatibility(): void
    {
        $this->postJson('/api/forgot-password', [
            'email' => $this->user->email,
        ])->assertStatus(200);

        $otpCode = '';
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$otpCode): bool {
            $otpCode = $mail->code;

            return true;
        });

        $this->postJson('/api/reset-password', [
            'email' => $this->user->email,
            'otp' => $otpCode,
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->user->refresh();
        $this->assertTrue(Hash::check('PasswordBaru123!', (string) $this->user->password));
    }

    public function test_reset_password_returns_indonesian_validation_messages(): void
    {
        $this->postJson('/api/forgot-password', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Email wajib diisi.');

        $this->postJson('/api/verify-reset-otp', [
            'email' => 'bukan-email',
            'otp' => '123',
        ])->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Format email tidak valid.')
            ->assertJsonPath('errors.otp.0', 'Kode OTP harus terdiri dari 6 digit angka.');
    }
}
