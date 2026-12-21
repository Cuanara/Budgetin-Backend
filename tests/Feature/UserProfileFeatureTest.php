<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserProfileFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => 'Nadia',
            'email' => 'nadia@example.com',
            'password' => 'PasswordLama123!',
            'email_verified_at' => now(),
        ]);

        /** @var string $token */
        $token = auth('api')->login($this->user);
        $this->token = $token;
        auth('api')->forgetUser();
    }

    public function test_user_can_update_name_and_jwt_session_remains_valid(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson("/api/users/{$this->user->id}", [
                'name' => 'Nadia Putri',
                'occupation' => 'Mahasiswa',
                'phone_number' => '081234567890',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.name', 'Nadia Putri')
            ->assertJsonPath('data.email', 'nadia@example.com');

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'name' => 'Nadia Putri',
            'email' => 'nadia@example.com',
            'occupation' => 'Mahasiswa',
            'phone_number' => '081234567890',
        ]);

        // Pastikan sesi JWT lama tetap aktif setelah update profil
        auth('api')->forgetUser();

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Nadia Putri')
            ->assertJsonPath('data.email', 'nadia@example.com');
    }

    public function test_update_profile_rejects_email_modification_and_name_over_30_chars(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson("/api/users/{$this->user->id}", [
                'name' => 'Nadia',
                'email' => 'baru@example.com',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseHas('users', [
            'id' => $this->user->id,
            'email' => 'nadia@example.com',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson("/api/users/{$this->user->id}", [
                'name' => str_repeat('a', 31),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_profile_update_rejects_whitespace_name_and_ignores_disallowed_fields(): void
    {
        // Nama hanya spasi -> 422
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson("/api/users/{$this->user->id}", [
                'name' => '     ',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        // Kirim field terlarang (password) & email null -> diabaikan, password & email tidak berubah
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->patchJson("/api/users/{$this->user->id}", [
                'name' => 'Nadia Aman',
                'email' => null,
                'password' => 'HackedPassword123!',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Nadia Aman')
            ->assertJsonPath('data.email', 'nadia@example.com');

        $this->user->refresh();
        $this->assertSame('nadia@example.com', $this->user->email);
        $this->assertTrue(Hash::check('PasswordLama123!', (string) $this->user->password));

        // PATCH payload kosong -> tetap 200 tanpa error
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->patchJson("/api/users/{$this->user->id}", [])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Nadia Aman');
    }

    public function test_profile_update_handles_avatar_upload_replace_and_removal(): void
    {
        Storage::fake('public');

        // Upload file non-gambar -> 422
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post("/api/users/{$this->user->id}", [
                '_method' => 'PUT',
                'avatar' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['avatar']);

        // Upload avatar pertama -> tersimpan di disk public
        $firstResponse = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post("/api/users/{$this->user->id}", [
                '_method' => 'PUT',
                'avatar' => UploadedFile::fake()->image('avatar1.png', 200, 200),
            ], ['Accept' => 'application/json'])
            ->assertStatus(200);

        $firstAvatarUrl = (string) $firstResponse->json('data.avatar');
        $firstAvatarPath = (string) $this->user->refresh()->avatar;
        $this->assertNotEmpty($firstAvatarUrl);
        $this->assertStringContainsString($firstAvatarPath, $firstAvatarUrl);
        Storage::disk('public')->assertExists($firstAvatarPath);

        // Ganti avatar -> file lama terhapus, file baru tersimpan
        $secondResponse = $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->post("/api/users/{$this->user->id}", [
                '_method' => 'PUT',
                'avatar' => UploadedFile::fake()->image('avatar2.png', 200, 200),
            ], ['Accept' => 'application/json'])
            ->assertStatus(200);

        $secondAvatarUrl = (string) $secondResponse->json('data.avatar');
        $secondAvatarPath = (string) $this->user->refresh()->avatar;
        $this->assertStringContainsString($secondAvatarPath, $secondAvatarUrl);
        Storage::disk('public')->assertMissing($firstAvatarPath);
        Storage::disk('public')->assertExists($secondAvatarPath);

        // Hapus avatar dengan null -> file terhapus dan kolom jadi null
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->patchJson("/api/users/{$this->user->id}", [
                'avatar' => null,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.avatar', null);

        Storage::disk('public')->assertMissing($secondAvatarPath);
    }

    public function test_user_cannot_update_another_users_profile(): void
    {
        $otherUser = User::factory()->create([
            'name' => 'Pengguna Lain',
            'email' => 'lain@example.com',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson("/api/users/{$otherUser->id}", [
                'name' => 'Coba Ubah',
            ])
            ->assertStatus(403)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('users', [
            'id' => $otherUser->id,
            'name' => 'Pengguna Lain',
        ]);
    }

    public function test_change_password_rejects_weak_and_reused_passwords(): void
    {
        // Tanpa huruf besar -> 422
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson('/api/change-password', [
                'current_password' => 'PasswordLama123!',
                'password' => 'password123!',
                'password_confirmation' => 'password123!',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Tanpa angka/simbol -> 422
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson('/api/change-password', [
                'current_password' => 'PasswordLama123!',
                'password' => 'PasswordBaru',
                'password_confirmation' => 'PasswordBaru',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Kurang dari 8 karakter -> 422
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson('/api/change-password', [
                'current_password' => 'PasswordLama123!',
                'password' => 'Pass1!',
                'password_confirmation' => 'Pass1!',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        // Sama dengan password lama -> 422
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson('/api/change-password', [
                'current_password' => 'PasswordLama123!',
                'password' => 'PasswordLama123!',
                'password_confirmation' => 'PasswordLama123!',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_change_password_checks_current_password_and_keeps_jwt_session_active(): void
    {
        // Password lama salah -> 422
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson('/api/change-password', [
                'current_password' => 'PasswordSalah123!',
                'password' => 'PasswordBaru123!',
                'password_confirmation' => 'PasswordBaru123!',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // Password baru valid sesuai aturan Figma -> 200
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson('/api/change-password', [
                'current_password' => 'PasswordLama123!',
                'password' => 'PasswordBaru123!',
                'password_confirmation' => 'PasswordBaru123!',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'Password berhasil diperbarui');

        $this->user->refresh();
        $this->assertTrue(Hash::check('PasswordBaru123!', (string) $this->user->password));

        // Sesi JWT lama tetap aktif setelah ganti password
        auth('api')->forgetUser();

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/me')
            ->assertStatus(200)
            ->assertJsonPath('data.email', 'nadia@example.com');

        // Login ulang menggunakan password baru berhasil
        $this->postJson('/api/login', [
            'email' => 'nadia@example.com',
            'password' => 'PasswordBaru123!',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }

    public function test_google_account_without_local_password_cannot_change_password(): void
    {
        $googleUser = User::factory()->create([
            'name' => 'Akun Google',
            'email' => 'google-user@example.com',
            'password' => null,
            'email_verified_at' => now(),
        ]);

        /** @var string $googleToken */
        $googleToken = auth('api')->login($googleUser);
        auth('api')->forgetUser();

        $this->withHeader('Authorization', 'Bearer '.$googleToken)
            ->putJson('/api/change-password', [
                'current_password' => 'PasswordApapun123!',
                'password' => 'PasswordBaru123!',
                'password_confirmation' => 'PasswordBaru123!',
            ])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Akun Google belum memiliki password lokal.');
    }
}
