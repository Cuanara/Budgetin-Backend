<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavingsGoalFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user, 'api');

        Wallet::create([
            'user_id' => $this->user->id,
            'name' => 'Dompet Utama',
            'balance' => 5000000,
        ]);
    }

    public function test_user_can_create_savings_goal_with_default_amount_and_active_status(): void
    {
        $response = $this->postJson('/api/savings-goals', [
            'name' => 'Dana Darurat',
            'target_amount' => 1000000,
            'target_date' => now()->addMonths(6)->format('Y-m-d'),
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'Tabungan berhasil dibuat.')
            ->assertJsonPath('data.name', 'Dana Darurat')
            ->assertJsonPath('data.target_amount', '1000000.00')
            ->assertJsonPath('data.current_amount', '0.00')
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('savings_goals', [
            'name' => 'Dana Darurat',
            'status' => 'active',
        ]);
    }

    public function test_user_can_list_view_deposits_and_deposit_into_newly_created_savings_goal(): void
    {
        $createResponse = $this->postJson('/api/savings-goals', [
            'name' => 'Dana Pendidikan',
            'target_amount' => 2000000,
        ])->assertStatus(201);

        $goalId = (string) $createResponse->json('data.id');

        $this->getJson('/api/savings-goals')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->getJson("/api/savings-goals/{$goalId}/deposits")
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(0, 'data');

        $this->postJson("/api/savings-goals/{$goalId}/deposits", [
            'amount' => 250000,
            'deposit_date' => now()->format('Y-m-d'),
            'notes' => 'Setoran pertama',
        ])->assertStatus(201)
            ->assertJsonPath('status', 'success');

        $this->getJson("/api/savings-goals/{$goalId}")
            ->assertStatus(200)
            ->assertJsonPath('data.current_amount', '250000.00');
    }

    public function test_user_can_update_and_delete_savings_goal(): void
    {
        $createResponse = $this->postJson('/api/savings-goals', [
            'name' => 'Liburan',
            'target_amount' => 3000000,
        ])->assertStatus(201);

        $goalId = (string) $createResponse->json('data.id');

        $this->putJson("/api/savings-goals/{$goalId}", [
            'name' => 'Liburan Bali',
            'target_amount' => 3500000,
        ])->assertStatus(201)
            ->assertJsonPath('data.name', 'Liburan Bali');

        $this->deleteJson("/api/savings-goals/{$goalId}")
            ->assertStatus(204);

        $this->assertSoftDeleted('savings_goals', ['id' => $goalId]);
    }
}
