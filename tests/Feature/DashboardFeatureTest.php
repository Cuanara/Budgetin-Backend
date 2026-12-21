<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Category;
use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Wallet $wallet;

    private Category $foodCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user, 'api');

        $this->wallet = Wallet::create([
            'user_id' => $this->user->id,
            'name' => 'Main Wallet',
            'balance' => 1650000,
        ]);

        $this->foodCategory = Category::create([
            'name' => 'Makan',
            'type' => 'expense',
            'color' => '#10B981',
        ]);
    }

    public function test_dashboard_summary_calculates_user_data_and_isolates_other_users(): void
    {
        $this->travelTo(Carbon::parse('2026-11-12 10:00:00', 'Asia/Jakarta'));

        Budget::create([
            'user_id' => $this->user->id,
            'month' => 11,
            'year' => 2026,
            'total_income' => 4000000,
        ]);

        // Transaksi milik user utama (tanggal 12 Nov -> 12 hari berjalan, 660.000 / 12 = 55.000/hari, sisa hari = 1.650.000 / 55.000 = 30 hari)
        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->foodCategory->id,
            'type' => 'expense',
            'amount' => 660000,
            'notes' => 'Makan siang',
            'transaction_date' => '2026-11-10',
        ]);

        // Tabungan milik user utama (terhubung lewat deposit.wallet)
        $emergencyGoal = SavingsGoal::create([
            'user_id' => $this->user->id,
            'name' => 'Dana Darurat',
            'target_amount' => 10000000,
            'current_amount' => 6000000,
            'status' => 'active',
        ]);
        SavingsDeposit::create([
            'savings_goal_id' => $emergencyGoal->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 6000000,
            'deposit_date' => '2026-11-05',
        ]);

        // Tabungan milik user utama (terhubung lewat wishlist)
        $wishlistGoal = SavingsGoal::create([
            'user_id' => $this->user->id,
            'name' => 'Wishlist',
            'target_amount' => 0,
            'current_amount' => 4650000,
            'status' => 'active',
        ]);
        Wishlist::forceCreate([
            'user_id' => $this->user->id,
            'savings_goal_id' => $wishlistGoal->id,
            'item_name' => 'Laptop Kerja',
            'category' => 'Barang',
            'price' => 20650000,
            'saved_amount' => 4650000,
            'delay_days' => 14,
            'delay_until' => '2026-11-26',
            'status' => 'delayed',
        ]);

        // Tabungan cancelled milik user utama tidak boleh dihitung
        $cancelledGoal = SavingsGoal::create([
            'user_id' => $this->user->id,
            'name' => 'Batal',
            'target_amount' => 5000000,
            'current_amount' => 999999,
            'status' => 'cancelled',
        ]);
        SavingsDeposit::create([
            'savings_goal_id' => $cancelledGoal->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 999999,
            'deposit_date' => '2026-11-01',
        ]);

        // Data milik user lain tidak boleh bocor ke user utama
        $otherUser = User::factory()->create();
        $otherWallet = Wallet::create([
            'user_id' => $otherUser->id,
            'name' => 'Main Wallet',
            'balance' => 99000000,
        ]);
        Transaction::create([
            'wallet_id' => $otherWallet->id,
            'category_id' => $this->foodCategory->id,
            'type' => 'expense',
            'amount' => 5000000,
            'notes' => 'Transaksi Orang Lain',
            'transaction_date' => '2026-11-10',
        ]);
        $otherGoal = SavingsGoal::create([
            'user_id' => $otherUser->id,
            'name' => 'Tabungan Orang Lain',
            'target_amount' => 50000000,
            'current_amount' => 25000000,
            'status' => 'active',
        ]);
        SavingsDeposit::create([
            'savings_goal_id' => $otherGoal->id,
            'wallet_id' => $otherWallet->id,
            'amount' => 25000000,
            'deposit_date' => '2026-11-05',
        ]);
        Wishlist::forceCreate([
            'user_id' => $otherUser->id,
            'savings_goal_id' => $otherGoal->id,
            'item_name' => 'Mobil Orang Lain',
            'category' => 'Barang',
            'price' => 100000000,
            'saved_amount' => 0,
            'delay_days' => 14,
            'delay_until' => '2026-11-26',
            'status' => 'delayed',
        ]);

        $response = $this->getJson('/api/dashboard');

        $response->assertStatus(200)
            ->assertJsonPath('data.current_balance.amount', 1650000)
            ->assertJsonPath('data.current_balance.estimated_daily_expense', 55000)
            ->assertJsonPath('data.current_balance.estimated_days_remaining', 30)
            ->assertJsonPath('data.current_savings.amount', 10650000)
            ->assertJsonPath('data.current_savings.total_wishlist_price', 20650000)
            ->assertJsonPath('data.current_savings.remaining_for_wishlist', 10000000)
            ->assertJsonPath('data.monthly_expense.total', 660000)
            ->assertJsonPath('data.expense_summary.budget_amount', 4000000)
            ->assertJsonPath('data.expense_summary.spent_amount', 660000)
            ->assertJsonPath('data.expense_summary.percentage_used', 16.5)
            ->assertJsonCount(1, 'data.monthly_expense.by_category')
            ->assertJsonCount(1, 'data.recent_transactions')
            ->assertJsonPath('data.recent_transactions.0.title', 'Makan siang');
    }

    public function test_dashboard_annual_expenses_isolates_per_user(): void
    {
        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->foodCategory->id,
            'type' => 'expense',
            'amount' => 300000,
            'transaction_date' => '2026-03-15',
        ]);
        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->foodCategory->id,
            'type' => 'expense',
            'amount' => 700000,
            'transaction_date' => '2026-11-10',
        ]);

        // Transaksi user lain di bulan yang sama
        $otherUser = User::factory()->create();
        $otherWallet = Wallet::create([
            'user_id' => $otherUser->id,
            'name' => 'Main Wallet',
            'balance' => 10000000,
        ]);
        Transaction::create([
            'wallet_id' => $otherWallet->id,
            'category_id' => $this->foodCategory->id,
            'type' => 'expense',
            'amount' => 9000000,
            'transaction_date' => '2026-11-10',
        ]);

        $response = $this->getJson('/api/dashboard/annual-expenses?year=2026');

        $response->assertStatus(200)
            ->assertJsonPath('data.year', 2026)
            ->assertJsonPath('data.total_expense', 1000000)
            ->assertJsonPath('data.monthly_expenses.2.month', 3)
            ->assertJsonPath('data.monthly_expenses.2.total', 300000)
            ->assertJsonPath('data.monthly_expenses.10.month', 11)
            ->assertJsonPath('data.monthly_expenses.10.total', 700000);
    }
}
