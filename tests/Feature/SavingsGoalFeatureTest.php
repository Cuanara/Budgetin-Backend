<?php

namespace Tests\Feature;

use App\Models\SavingsDeposit;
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

        $this->assertDatabaseHas('wallets', [
            'user_id' => $this->user->id,
            'balance' => 4750000,
        ]);
    }

    public function test_deposit_fails_when_wallet_balance_is_insufficient(): void
    {
        $createResponse = $this->postJson('/api/savings-goals', [
            'name' => 'Beli Laptop',
            'target_amount' => 10000000,
        ])->assertStatus(201);

        $goalId = (string) $createResponse->json('data.id');

        $this->postJson("/api/savings-goals/{$goalId}/deposits", [
            'amount' => 6000000,
            'deposit_date' => now()->format('Y-m-d'),
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);

        $this->assertDatabaseHas('wallets', [
            'user_id' => $this->user->id,
            'balance' => 5000000,
        ]);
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

    public function test_deposit_completes_goal_when_target_reached_and_blocks_over_target_or_inactive_goal(): void
    {
        $createResponse = $this->postJson('/api/savings-goals', [
            'name' => 'Target Singkat',
            'target_amount' => 500000,
        ])->assertStatus(201);

        $goalId = (string) $createResponse->json('data.id');

        // Melebihi sisa target -> 422
        $this->postJson("/api/savings-goals/{$goalId}/deposits", [
            'amount' => 600000,
            'deposit_date' => now()->format('Y-m-d'),
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);

        // Setor pas mencapai target -> status otomatis completed & saldo wallet berkurang
        $this->postJson("/api/savings-goals/{$goalId}/deposits", [
            'amount' => 500000,
            'deposit_date' => now()->format('Y-m-d'),
            'notes' => 'Lunas target',
        ])->assertStatus(201);

        $this->assertDatabaseHas('savings_goals', [
            'id' => $goalId,
            'current_amount' => 500000,
            'status' => 'completed',
        ]);

        $this->assertDatabaseHas('wallets', [
            'user_id' => $this->user->id,
            'balance' => 4500000,
        ]);

        // Setor lagi ke target yang sudah completed -> 422
        $this->postJson("/api/savings-goals/{$goalId}/deposits", [
            'amount' => 10000,
            'deposit_date' => now()->format('Y-m-d'),
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['savings_goal']);
    }

    public function test_other_user_cannot_access_or_deposit_into_owned_savings_goal(): void
    {
        $createResponse = $this->postJson('/api/savings-goals', [
            'name' => 'Tabungan Pribadi User A',
            'target_amount' => 1000000,
        ])->assertStatus(201);

        $goalId = (string) $createResponse->json('data.id');

        $this->postJson("/api/savings-goals/{$goalId}/deposits", [
            'amount' => 100000,
            'deposit_date' => now()->format('Y-m-d'),
        ])->assertStatus(201);

        $otherUser = User::factory()->create();
        Wallet::create([
            'user_id' => $otherUser->id,
            'name' => 'Dompet User B',
            'balance' => 2000000,
        ]);

        $this->actingAs($otherUser, 'api');

        $this->getJson("/api/savings-goals/{$goalId}")->assertStatus(404);
        $this->getJson("/api/savings-goals/{$goalId}/deposits")->assertStatus(404);
        $this->postJson("/api/savings-goals/{$goalId}/deposits", [
            'amount' => 50000,
            'deposit_date' => now()->format('Y-m-d'),
        ])->assertStatus(404);
    }

    public function test_index_returns_legacy_savings_goals_with_null_wallet_deposits(): void
    {
        $createResponse = $this->postJson('/api/savings-goals', [
            'name' => 'PC Gaming',
            'target_amount' => 5000000,
        ])->assertStatus(201);

        $goalId = (string) $createResponse->json('data.id');

        SavingsDeposit::create([
            'savings_goal_id' => $goalId,
            'wallet_id' => null,
            'amount' => 50000,
            'deposit_date' => now()->format('Y-m-d'),
            'notes' => 'Deposit lama tanpa wallet_id',
        ]);

        $this->getJson('/api/savings-goals')
            ->assertStatus(200)
            ->assertJsonFragment([
                'id' => $goalId,
                'name' => 'PC Gaming',
            ]);
    }

    public function test_create_savings_goal_rejects_past_target_date_and_non_positive_amount(): void
    {
        $this->postJson('/api/savings-goals', [
            'name' => 'Target Kadaluarsa',
            'target_amount' => 1000000,
            'target_date' => now()->subDay()->format('Y-m-d'),
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['target_date']);

        $this->postJson('/api/savings-goals', [
            'name' => 'Target Nol',
            'target_amount' => 0,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['target_amount']);
    }

    public function test_deleting_savings_goal_with_existing_deposits_soft_deletes_goal_cleanly(): void
    {
        $createResponse = $this->postJson('/api/savings-goals', [
            'name' => 'Dana Cadangan',
            'target_amount' => 1500000,
            'target_date' => now()->addMonths(3)->format('Y-m-d'),
        ])->assertStatus(201);

        $goalId = (string) $createResponse->json('data.id');

        $this->postJson("/api/savings-goals/{$goalId}/deposits", [
            'amount' => 300000,
            'deposit_date' => now()->format('Y-m-d'),
            'notes' => 'Setoran awal',
        ])->assertStatus(201);

        $this->deleteJson("/api/savings-goals/{$goalId}")
            ->assertStatus(204);

        $this->assertSoftDeleted('savings_goals', ['id' => $goalId]);

        $this->getJson('/api/savings-goals')
            ->assertStatus(200)
            ->assertJsonMissing(['id' => $goalId]);
    }
}
