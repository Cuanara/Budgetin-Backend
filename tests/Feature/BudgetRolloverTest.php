<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Category;
use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Models\Wallet;
use App\Models\Wishlist;
use App\Notifications\BudgetRolloverReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use NotificationChannels\Fcm\FcmChannel;
use Tests\TestCase;

class BudgetRolloverTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Wallet $wallet;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user, 'api');

        $this->wallet = Wallet::create([
            'user_id' => $this->user->id,
            'name' => 'Dompet Utama',
            'balance' => 5000000,
        ]);

        $this->category = Category::create([
            'name' => 'Makan',
            'type' => 'expense',
        ]);
    }

    public function test_check_rollover_returns_previous_month_remaining_and_savings_options(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 11,
            'year' => 2026,
            'total_income' => 3000000,
        ]);

        Transaction::create([
            'user_id' => $this->user->id,
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->category->id,
            'type' => 'expense',
            'amount' => 2500000,
            'transaction_date' => '2026-11-20',
        ]);

        $goal = SavingsGoal::create([
            'user_id' => $this->user->id,
            'name' => 'Dana Darurat',
            'target_amount' => 10000000,
            'current_amount' => 6000000,
            'status' => 'active',
        ]);

        SavingsDeposit::create([
            'savings_goal_id' => $goal->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 6000000,
            'deposit_date' => '2026-11-01',
        ]);

        $response = $this->getJson('/api/budgets/rollover/check');

        $response->assertStatus(200)
            ->assertJsonPath('data.needs_rollover', true)
            ->assertJsonPath('data.previous_month', 11)
            ->assertJsonPath('data.previous_year', 2026)
            ->assertJsonPath('data.previous_month_name', 'November')
            ->assertJsonPath('data.total_budget', 3000000)
            ->assertJsonPath('data.total_spent', 2500000)
            ->assertJsonPath('data.remaining_budget', 500000)
            ->assertJsonCount(1, 'data.savings_options');
    }

    public function test_process_rollover_to_next_month_budget_and_prevent_duplicate(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 11,
            'year' => 2026,
            'total_income' => 3000000,
        ]);

        Transaction::create([
            'user_id' => $this->user->id,
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->category->id,
            'type' => 'expense',
            'amount' => 2500000,
            'transaction_date' => '2026-11-20',
        ]);

        $this->postJson('/api/budgets/rollover', [
            'target_type' => 'next_month_budget',
        ])->assertStatus(200)
            ->assertJsonPath('data.target_type', 'next_month_budget')
            ->assertJsonPath('data.allocated_amount', 500000);

        $this->assertDatabaseHas('budgets', [
            'user_id' => $this->user->id,
            'month' => 12,
            'year' => 2026,
            'total_income' => 500000,
        ]);

        // Tidak boleh rollover dua kali untuk periode yang sama
        $this->postJson('/api/budgets/rollover', [
            'target_type' => 'next_month_budget',
        ])->assertStatus(422);
    }

    public function test_process_rollover_to_savings_goal_and_budget_check_rollover_command(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-01 00:01:00', 'Asia/Jakarta'));

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 11,
            'year' => 2026,
            'total_income' => 3000000,
        ]);

        Transaction::create([
            'user_id' => $this->user->id,
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->category->id,
            'type' => 'expense',
            'amount' => 2500000,
            'transaction_date' => '2026-11-20',
        ]);

        $this->artisan('budget:check-rollover')->assertSuccessful();

        Notification::assertSentTo($this->user, BudgetRolloverReminder::class, function ($notification) {
            $data = $notification->toArray($this->user);

            return ($data['month_name'] ?? null) === 'November'
                && ($data['total_budget'] ?? null) === 3000000.0
                && ($data['total_spent'] ?? null) === 2500000.0
                && ($data['remaining_budget'] ?? null) === 500000.0;
        });

        $goal = SavingsGoal::create([
            'user_id' => $this->user->id,
            'name' => 'Dana Darurat',
            'target_amount' => 10000000,
            'current_amount' => 1000000,
            'status' => 'active',
        ]);

        SavingsDeposit::create([
            'savings_goal_id' => $goal->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 1000000,
            'deposit_date' => '2026-11-01',
        ]);

        $this->postJson('/api/budgets/rollover', [
            'target_type' => 'savings_goal',
            'savings_goal_id' => $goal->id,
        ])->assertStatus(200)
            ->assertJsonPath('data.target_name', 'Dana Darurat')
            ->assertJsonPath('data.allocated_amount', 500000);

        $this->assertDatabaseHas('savings_goals', [
            'id' => $goal->id,
            'current_amount' => 1500000,
        ]);
    }

    public function test_year_rollover_december_to_january_and_allocation_recalculation(): void
    {
        $this->travelTo(Carbon::parse('2027-01-01 08:00:00', 'Asia/Jakarta'));

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 12,
            'year' => 2026,
            'total_income' => 2000000,
        ]);

        Transaction::create([
            'user_id' => $this->user->id,
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->category->id,
            'type' => 'expense',
            'amount' => 1500000,
            'transaction_date' => '2026-12-15',
        ]);

        // Bulan Januari 2027 sudah punya alokasi 40%
        $janBudget = Budget::create([
            'user_id' => $this->user->id,
            'month' => 1,
            'year' => 2027,
            'total_income' => 0,
        ]);

        $janBudget->allocations()->create([
            'category_id' => $this->category->id,
            'percentage' => 40,
            'allocated_amount' => 0,
        ]);

        $this->getJson('/api/budgets/rollover/check')
            ->assertStatus(200)
            ->assertJsonPath('data.needs_rollover', true)
            ->assertJsonPath('data.previous_month', 12)
            ->assertJsonPath('data.previous_year', 2026)
            ->assertJsonPath('data.previous_month_name', 'Desember');

        $this->postJson('/api/budgets/rollover', [
            'target_type' => 'next_month_budget',
        ])->assertStatus(200)
            ->assertJsonPath('data.allocated_amount', 500000);

        $this->assertDatabaseHas('budgets', [
            'id' => $janBudget->id,
            'month' => 1,
            'year' => 2027,
            'total_income' => 500000,
        ]);

        $this->assertDatabaseHas('budget_allocations', [
            'budget_id' => $janBudget->id,
            'percentage' => 40,
            'allocated_amount' => 200000,
        ]);
    }

    public function test_zero_remaining_budget_and_skip_and_other_user_goal_isolation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 11,
            'year' => 2026,
            'total_income' => 1000000,
        ]);

        // Pengeluaran melebihi budget -> sisa 0
        Transaction::create([
            'user_id' => $this->user->id,
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->category->id,
            'type' => 'expense',
            'amount' => 1200000,
            'transaction_date' => '2026-11-20',
        ]);

        $this->getJson('/api/budgets/rollover/check')
            ->assertStatus(200)
            ->assertJsonPath('data.needs_rollover', false)
            ->assertJsonPath('data.remaining_budget', 0);

        $this->postJson('/api/budgets/rollover', [
            'target_type' => 'next_month_budget',
        ])->assertStatus(422);

        // Skip tetap boleh dilakukan
        $this->postJson('/api/budgets/rollover', [
            'target_type' => 'skip',
        ])->assertStatus(200)
            ->assertJsonPath('data.target_type', 'skipped');

        // User lain tidak bisa memakai savings_goal_id milik user lain
        $otherUser = User::factory()->create();
        $otherWallet = Wallet::create([
            'user_id' => $otherUser->id,
            'name' => 'Dompet Lain',
            'balance' => 1000000,
        ]);
        $otherGoal = SavingsGoal::create([
            'user_id' => $otherUser->id,
            'name' => 'Rahasia',
            'target_amount' => 5000000,
            'current_amount' => 0,
            'status' => 'active',
        ]);
        SavingsDeposit::create([
            'savings_goal_id' => $otherGoal->id,
            'wallet_id' => $otherWallet->id,
            'amount' => 100000,
            'deposit_date' => '2026-11-01',
        ]);

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 10,
            'year' => 2026,
            'total_income' => 1000000,
        ]);

        $this->postJson('/api/budgets/rollover', [
            'source_month' => 10,
            'source_year' => 2026,
            'target_type' => 'savings_goal',
            'savings_goal_id' => $otherGoal->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['savings_goal_id']);
    }

    public function test_next_month_budget_persists_when_fetching_get_budgets_and_wishlist_rollover(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));

        // Main wallet saldo 1.000.000
        $this->wallet->update(['balance' => 1000000]);

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 11,
            'year' => 2026,
            'total_income' => 3000000,
        ]);

        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->category->id,
            'type' => 'expense',
            'amount' => 2500000,
            'transaction_date' => '2026-11-20',
        ]);

        $this->postJson('/api/budgets/rollover', [
            'target_type' => 'next_month_budget',
        ])->assertStatus(200);

        // Saat GET /api/budgets dipanggil, total_income harus tetap 1.000.000 + 500.000 = 1.500.000 (tidak tertimpa)
        $this->getJson('/api/budgets')
            ->assertStatus(200)
            ->assertJsonPath('data.total_income', 1500000);

        // Test rollover ke wishlist milik user lain -> 404
        $otherUser = User::factory()->create();
        $otherWishlist = Wishlist::forceCreate([
            'user_id' => $otherUser->id,
            'item_name' => 'Milik Orang Lain',
            'category' => 'Barang',
            'price' => 1000000,
            'delay_days' => 7,
            'delay_until' => '2026-12-10',
            'status' => 'delayed',
        ]);

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 10,
            'year' => 2026,
            'total_income' => 1000000,
        ]);

        $this->postJson('/api/budgets/rollover', [
            'source_month' => 10,
            'source_year' => 2026,
            'target_type' => 'wishlist',
            'wishlist_id' => $otherWishlist->id,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['wishlist_id']);

        // Test rollover ke wishlist milik sendiri
        $myWishlist = Wishlist::forceCreate([
            'user_id' => $this->user->id,
            'item_name' => 'Headphone',
            'category' => 'Barang',
            'price' => 1000000,
            'delay_days' => 7,
            'delay_until' => '2026-12-10',
            'status' => 'delayed',
        ]);

        $this->postJson('/api/budgets/rollover', [
            'source_month' => 10,
            'source_year' => 2026,
            'target_type' => 'wishlist',
            'wishlist_id' => $myWishlist->id,
        ])->assertStatus(200)
            ->assertJsonPath('data.allocated_amount', 1000000)
            ->assertJsonPath('data.target_name', 'Wishlist');

        $this->assertDatabaseHas('wishlists', [
            'id' => $myWishlist->id,
            'saved_amount' => 1000000,
        ]);
    }

    public function test_emergency_fund_and_rollover_history_endpoint(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta'));

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 11,
            'year' => 2026,
            'total_income' => 3000000,
        ]);

        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->category->id,
            'type' => 'expense',
            'amount' => 2500000,
            'transaction_date' => '2026-11-20',
        ]);

        $this->postJson('/api/budgets/rollover', [
            'target_type' => 'emergency_fund',
        ])->assertStatus(200)
            ->assertJsonPath('data.target_name', 'Dana Darurat')
            ->assertJsonPath('data.allocated_amount', 500000);

        $this->getJson('/api/budgets/rollover/history')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.month', 11)
            ->assertJsonPath('data.0.year', 2026)
            ->assertJsonPath('data.0.month_name', 'November')
            ->assertJsonPath('data.0.rollover_amount', 500000)
            ->assertJsonPath('data.0.rollover_target', 'emergency_fund');
    }

    public function test_rollover_notification_uses_fcm_channel_when_device_token_exists_and_skips_processed_budgets(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-01 00:01:00', 'Asia/Jakarta'));

        $budget = Budget::create([
            'user_id' => $this->user->id,
            'month' => 11,
            'year' => 2026,
            'total_income' => 3000000,
        ]);

        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->category->id,
            'type' => 'expense',
            'amount' => 2500000,
            'transaction_date' => '2026-11-20',
        ]);

        UserDeviceToken::create([
            'user_id' => $this->user->id,
            'token' => 'fcm-device-token-123',
            'platform' => 'android',
        ]);

        $this->artisan('budget:check-rollover')->assertSuccessful();

        Notification::assertSentTo($this->user, BudgetRolloverReminder::class, function (BudgetRolloverReminder $notification, array $channels) use ($budget) {
            $data = $notification->toArray($this->user);

            return in_array('database', $channels, true)
                && in_array('broadcast', $channels, true)
                && in_array(FcmChannel::class, $channels, true)
                && $notification->databaseType($this->user) === 'budget_rollover_reminder'
                && $notification->broadcastType() === 'budget_rollover_reminder'
                && ($data['budget_id'] ?? null) === $budget->id
                && ($data['month'] ?? null) === 11
                && ($data['year'] ?? null) === 2026
                && ($data['month_name'] ?? null) === 'November'
                && ($data['total_budget'] ?? null) === 3000000.0
                && ($data['total_spent'] ?? null) === 2500000.0
                && ($data['remaining_budget'] ?? null) === 500000.0;
        });

        // Jika command dijalankan dua kali sebelum alokasi selesai, notifikasi tidak dikirim berulang kali
        $this->artisan('budget:check-rollover')->assertSuccessful();
        Notification::assertSentToTimes($this->user, BudgetRolloverReminder::class, 1);
        $this->assertNotNull($budget->fresh()->rollover_notified_at);

        // Setelah alokasi selesai, pop-up tidak muncul lagi (needs_rollover = false, is_rollover_completed = true)
        $this->postJson('/api/budgets/rollover', [
            'target_type' => 'next_month_budget',
        ])->assertStatus(200);

        $this->getJson('/api/budgets/rollover/check')
            ->assertStatus(200)
            ->assertJsonPath('data.needs_rollover', false)
            ->assertJsonPath('data.is_rollover_completed', true);

        // Command tidak mengirim notifikasi lagi
        Notification::fake();
        $this->artisan('budget:check-rollover')->assertSuccessful();
        Notification::assertNothingSent();
    }
}
