<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_login_rate_limit_blocks_after_five_attempts_per_email_and_isolates_other_emails(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/api/login', [
                'email' => 'target@example.com',
                'password' => 'wrong-password',
            ]);

            $this->assertNotSame(429, $response->status());
        }

        $blocked = $this->postJson('/api/login', [
            'email' => 'target@example.com',
            'password' => 'wrong-password',
        ]);

        $blocked->assertStatus(429)
            ->assertJson([
                'status' => 'error',
                'message' => 'Terlalu banyak permintaan. Silakan coba lagi nanti.',
            ])
            ->assertJsonStructure(['retry_after']);

        $otherEmailResponse = $this->postJson('/api/login', [
            'email' => 'other@example.com',
            'password' => 'wrong-password',
        ]);

        $this->assertNotSame(429, $otherEmailResponse->status());
    }

    public function test_otp_resend_and_verify_are_rate_limited_per_email_and_ip(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $response = $this->postJson('/api/resend-otp', [
                'email' => 'otp-user@example.com',
            ]);

            $this->assertNotSame(429, $response->status());
        }

        $this->postJson('/api/resend-otp', [
            'email' => 'otp-user@example.com',
        ])->assertStatus(429);

        $otherResend = $this->postJson('/api/resend-otp', [
            'email' => 'another-otp@example.com',
        ]);
        $this->assertNotSame(429, $otherResend->status());

        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/api/verify-otp', [
                'email' => 'otp-user@example.com',
                'otp' => '000000',
            ]);

            $this->assertNotSame(429, $response->status());
        }

        $this->postJson('/api/verify-otp', [
            'email' => 'otp-user@example.com',
            'otp' => '000000',
        ])->assertStatus(429);
    }

    public function test_forgot_and_reset_password_are_rate_limited(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $response = $this->postJson('/api/forgot-password', [
                'email' => 'reset@example.com',
            ]);

            $this->assertNotSame(429, $response->status());
        }

        $this->postJson('/api/forgot-password', [
            'email' => 'reset@example.com',
        ])->assertStatus(429);

        // Pastikan kuota reset-password terpisah meskipun menggunakan email yang sama
        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/api/reset-password', [
                'email' => 'reset@example.com',
                'otp' => '123456',
                'password' => 'PasswordBaru123!',
                'password_confirmation' => 'PasswordBaru123!',
            ]);

            $this->assertNotSame(429, $response->status());
        }

        $this->postJson('/api/reset-password', [
            'email' => 'reset@example.com',
            'otp' => '123456',
            'password' => 'PasswordBaru123!',
            'password_confirmation' => 'PasswordBaru123!',
        ])->assertStatus(429);
    }

    public function test_register_endpoint_is_rate_limited_to_prevent_bot_spam(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $response = $this->postJson('/api/register', []);
            $this->assertNotSame(429, $response->status());
        }

        $this->postJson('/api/register', [])
            ->assertStatus(429)
            ->assertJsonPath('status', 'error');
    }

    public function test_abuse_prone_authenticated_endpoints_and_global_api_are_rate_limited(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $this->actingAs($userA, 'api');

        for ($i = 0; $i < 5; $i++) {
            $response = $this->putJson('/api/change-password', []);
            $this->assertNotSame(429, $response->status());
        }
        $this->putJson('/api/change-password', [])->assertStatus(429);

        Cache::flush();

        for ($i = 0; $i < 10; $i++) {
            $response = $this->getJson('/api/financial-reports/export');
            $this->assertNotSame(429, $response->status());
        }
        $this->getJson('/api/financial-reports/export')->assertStatus(429);

        Cache::flush();

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/me')->assertStatus(200);
        }
        $this->getJson('/api/me')->assertStatus(429);

        $this->actingAs($userB, 'api');
        $this->getJson('/api/me')->assertStatus(200);
    }
}
