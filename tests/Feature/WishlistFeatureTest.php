<?php

namespace Tests\Feature;

use App\Models\SavingsGoal;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Wishlist;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WishlistFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Wallet $wishlistWallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user, 'api');

        $this->wishlistWallet = Wallet::create([
            'user_id' => $this->user->id,
            'name' => 'Wishlist',
            'balance' => 0,
        ]);
    }

    public function test_create_wishlist_and_progress_uses_shared_wishlist_wallet_balance(): void
    {
        $this->wishlistWallet->update(['balance' => 50000000]);

        $sepatu = $this->postJson('/api/wishlists', [
            'item_name' => 'Sepatu Lari',
            'category' => 'Barang',
            'purchase_url' => 'https://tokopedia.com/sepatu-lari',
            'price' => 1000000,
            'delay_days' => 7,
        ])->assertStatus(201);

        $sepatu->assertJsonPath('data.progress_percentage', 100)
            ->assertJsonPath('data.is_balance_sufficient', true)
            ->assertJsonPath('data.shortfall', 0)
            ->assertJsonPath('data.remaining_after_purchase', 49000000)
            ->assertJsonPath('data.in_savings', false);

        $jazz = $this->postJson('/api/wishlists', [
            'item_name' => 'Honda Jazz',
            'category' => 'Barang',
            'price' => 100000000,
            'delay_days' => 14,
        ])->assertStatus(201);

        $jazz->assertJsonPath('data.progress_percentage', 50)
            ->assertJsonPath('data.is_balance_sufficient', false)
            ->assertJsonPath('data.shortfall', 50000000);

        $index = $this->getJson('/api/wishlists?tab=active')->assertStatus(200);
        $index->assertJsonPath('data.total_wishlist_savings', 50000000)
            ->assertJsonPath('data.remaining_needed_for_all_wishlists', 51000000)
            ->assertJsonPath('data.active_count', 2)
            ->assertJsonPath('data.archived_count', 0)
            ->assertJsonPath('data.expired_count', 0)
            ->assertJsonCount(2, 'data.items');
    }

    public function test_expired_wishlist_with_insufficient_balance_stays_pending_and_can_move_to_savings(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 09:00:00', 'Asia/Jakarta'));
        $this->wishlistWallet->update(['balance' => 50000000]);

        $createResponse = $this->postJson('/api/wishlists', [
            'item_name' => 'White House',
            'category' => 'Barang',
            'price' => 500000000,
            'delay_days' => 10,
        ])->assertStatus(201);

        $wishlistId = (string) $createResponse->json('data.id');

        // Masa tunda habis pada 2026-11-11 tapi saldo belum cukup (10%)
        $this->travelTo(Carbon::parse('2026-11-11 09:00:00', 'Asia/Jakarta'));

        $listResponse = $this->getJson('/api/wishlists?tab=active&filter=delay_ended');
        $listResponse->assertStatus(200)
            ->assertJsonPath('data.expired_count', 1)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $wishlistId)
            ->assertJsonPath('data.items.0.status', 'pending_decision')
            ->assertJsonPath('data.items.0.status_label', 'Masa Tunda Selesai')
            ->assertJsonPath('data.items.0.progress_percentage', 10)
            ->assertJsonPath('data.items.0.is_balance_sufficient', false);

        // User klik "Masukkan wishlist pada tabungan" + aktifkan toggle notifikasi
        $this->postJson("/api/wishlists/{$wishlistId}/move-to-savings", [
            'notify_when_sufficient' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.in_savings', true)
            ->assertJsonPath('data.notify_when_sufficient', true)
            ->assertJsonPath('data.status', 'pending_decision');

        // Tetap tampil di halaman Wishlist AND tampil di dropdown Wishlist pada GET /api/savings-goals
        $this->getJson('/api/wishlists?tab=active')
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $wishlistId, 'in_savings' => true]);

        $savingsResponse = $this->getJson('/api/savings-goals')->assertStatus(200);
        $savingsResponse->assertJsonFragment([
            'id' => $wishlistId,
            'item_name' => 'White House',
            'in_savings' => true,
        ]);
    }

    public function test_manual_archive_pauses_countdown_and_unarchive_resumes_remaining_days(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 09:00:00', 'Asia/Jakarta'));

        $createResponse = $this->postJson('/api/wishlists', [
            'item_name' => 'Laptop Kerja',
            'category' => 'Barang',
            'price' => 10000000,
            'delay_days' => 14,
        ])->assertStatus(201);

        $wishlistId = (string) $createResponse->json('data.id');

        // 4 hari berlalu -> sisa 10 hari -> arsipkan manual
        $this->travelTo(Carbon::parse('2026-11-05 09:00:00', 'Asia/Jakarta'));

        $this->postJson("/api/wishlists/{$wishlistId}/archive")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.remaining_days', 10)
            ->assertJsonPath('data.is_countdown_paused', true);

        // 5 hari berlalu -> sisa waktu tidak berkurang selama diarsipkan
        $this->travelTo(Carbon::parse('2026-11-10 09:00:00', 'Asia/Jakarta'));

        $this->getJson("/api/wishlists/{$wishlistId}")
            ->assertStatus(200)
            ->assertJsonPath('data.remaining_days', 10)
            ->assertJsonPath('data.is_countdown_paused', true);

        // Unarchive -> lanjutkan sisa 10 hari
        $this->postJson("/api/wishlists/{$wishlistId}/unarchive")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'delayed')
            ->assertJsonPath('data.delay_until', '2026-11-20')
            ->assertJsonPath('data.remaining_days', 10)
            ->assertJsonPath('data.is_countdown_paused', false);
    }

    public function test_confirm_purchase_true_deducts_wishlist_wallet_and_false_archives(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 09:00:00', 'Asia/Jakarta'));
        $this->wishlistWallet->update(['balance' => 2350000]);

        $w1 = $this->postJson('/api/wishlists', [
            'item_name' => 'Sepatu Lari',
            'category' => 'Barang',
            'price' => 850000,
            'delay_days' => 7,
        ])->assertStatus(201)->json('data');

        $w2 = $this->postJson('/api/wishlists', [
            'item_name' => 'Headphone',
            'category' => 'Barang',
            'price' => 800000,
            'delay_days' => 7,
        ])->assertStatus(201)->json('data');

        // Masa tunda berakhir
        $this->travelTo(Carbon::parse('2026-11-08 09:00:00', 'Asia/Jakarta'));

        // Konfirmasi jadi beli w1 -> status bought (Tercapai) & saldo wallet Wishlist berkurang 2.350.000 - 850.000 = 1.500.000
        $this->postJson("/api/wishlists/{$w1['id']}/confirm-purchase", [
            'purchased' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'bought')
            ->assertJsonPath('data.status_label', 'Tercapai')
            ->assertJsonPath('data.wishlist_wallet_balance', 1500000);

        $this->assertDatabaseHas('wallets', [
            'id' => $this->wishlistWallet->id,
            'balance' => 1500000,
        ]);

        // Konfirmasi tidak jadi beli w2 -> masuk arsip, saldo tetap 1.500.000
        $this->postJson("/api/wishlists/{$w2['id']}/confirm-purchase", [
            'purchased' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'archived');

        $this->assertDatabaseHas('wallets', [
            'id' => $this->wishlistWallet->id,
            'balance' => 1500000,
        ]);

        // Tab Aktif masih menampilkan item Tercapai sesuai desain
        $this->getJson('/api/wishlists?tab=active&filter=achieved')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $w1['id']);
    }

    public function test_prune_expired_archived_wishlists_after_30_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));

        $goal = SavingsGoal::create([
            'name' => 'Wishlist',
            'target_amount' => 0,
            'current_amount' => 0,
            'status' => 'active',
        ]);

        $oldArchived = Wishlist::create([
            'user_id' => $this->user->id,
            'savings_goal_id' => $goal->id,
            'item_name' => 'Arsip Lama 35 Hari',
            'category' => 'Barang',
            'price' => 300000,
            'saved_amount' => 0,
            'delay_days' => 7,
            'delay_until' => '2026-10-20',
            'status' => 'archived',
            'archived_at' => Carbon::now('Asia/Jakarta')->subDays(35),
        ]);

        $recentArchived = Wishlist::create([
            'user_id' => $this->user->id,
            'savings_goal_id' => $goal->id,
            'item_name' => 'Arsip Baru 10 Hari',
            'category' => 'Barang',
            'price' => 400000,
            'saved_amount' => 0,
            'delay_days' => 7,
            'delay_until' => '2026-11-15',
            'status' => 'archived',
            'archived_at' => Carbon::now('Asia/Jakarta')->subDays(10),
        ]);

        $this->artisan('wishlists:prune-archived', ['--days' => 30])
            ->assertExitCode(0);

        $this->assertSoftDeleted('wishlists', ['id' => $oldArchived->id]);
        $this->assertNotSoftDeleted('wishlists', ['id' => $recentArchived->id]);
    }

    public function test_search_filter_sorting_and_user_isolation(): void
    {
        $this->postJson('/api/wishlists', [
            'item_name' => 'Go To Bali',
            'category' => 'Non Barang',
            'price' => 10000000,
            'delay_days' => 14,
        ])->assertStatus(201);

        $cheap = $this->postJson('/api/wishlists', [
            'item_name' => 'Sepatu Sekolah',
            'category' => 'Barang',
            'price' => 850000,
            'delay_days' => 7,
        ])->assertStatus(201)->json('data');

        // Sort price_asc (Budget Terkecil)
        $this->getJson('/api/wishlists?tab=active&sort=price_asc')
            ->assertStatus(200)
            ->assertJsonPath('data.items.0.item_name', 'Sepatu Sekolah')
            ->assertJsonPath('data.items.1.item_name', 'Go To Bali');

        // Search item_name
        $this->getJson('/api/wishlists?tab=active&search=Bali')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.item_name', 'Go To Bali');

        // Filter delay_not_ended
        $this->getJson('/api/wishlists?tab=active&filter=delay_not_ended')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.items');

        // Isolasi user lain
        $otherUser = User::factory()->create();
        $this->actingAs($otherUser, 'api');

        $this->postJson("/api/wishlists/{$cheap['id']}/archive")
            ->assertStatus(404);
    }

    public function test_category_target_budget_and_minimum_delay_validation(): void
    {
        $this->postJson('/api/wishlists', [
            'item_name' => 'Sepatu lari',
            'category' => 'Barang',
            'target_budget' => 8000000,
            'delay_days' => 3,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['delay_days']);

        $this->postJson('/api/wishlists', [
            'item_name' => 'Sepatu lari',
            'category' => 'Elektronik',
            'target_budget' => 8000000,
            'delay_days' => 7,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['category']);

        $this->postJson('/api/wishlists', [
            'item_name' => 'Kursus UI/UX',
            'category' => 'Non Barang',
            'target_budget' => 1500000,
            'delay_days' => 7,
        ])->assertStatus(201)
            ->assertJsonPath('data.category', 'Non Barang')
            ->assertJsonPath('data.price', 1500000)
            ->assertJsonPath('data.target_budget', 1500000);
    }

    public function test_deposit_into_wishlist_savings_goal_syncs_wallet_dropdown_and_purchase_deduction(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 09:00:00', 'Asia/Jakarta'));

        $mainWallet = Wallet::create([
            'user_id' => $this->user->id,
            'name' => 'Main Wallet',
            'balance' => 3000000,
        ]);

        $created = $this->postJson('/api/wishlists', [
            'item_name' => 'Headphone Studio',
            'category' => 'Barang',
            'price' => 1000000,
            'delay_days' => 7,
        ])->assertStatus(201)->json('data');

        $wishlistId = (string) $created['id'];
        $savingsGoalId = (string) $created['savings_goal_id'];

        $this->travelTo(Carbon::parse('2026-11-08 09:00:00', 'Asia/Jakarta'));

        // Masukkan ke tabungan
        $this->postJson("/api/wishlists/{$wishlistId}/move-to-savings", [
            'notify_when_sufficient' => true,
        ])->assertStatus(200);

        // Setor ke kantong Tabungan Wishlist (dari Main Wallet)
        $this->postJson("/api/savings-goals/{$savingsGoalId}/deposits", [
            'amount' => 1000000,
            'deposit_date' => '2026-11-08',
            'notes' => 'Setoran untuk tabungan wishlist',
        ])->assertStatus(201);

        // Main Wallet berkurang, wallet Wishlist & SavingsGoal Wishlist sama-sama jadi 1.000.000
        $this->assertDatabaseHas('wallets', ['id' => $mainWallet->id, 'balance' => 2000000]);
        $this->assertDatabaseHas('wallets', ['id' => $this->wishlistWallet->id, 'balance' => 1000000]);
        $this->assertDatabaseHas('savings_goals', ['id' => $savingsGoalId, 'current_amount' => 1000000, 'status' => 'active']);

        // Dropdown Wishlist di GET /api/savings-goals langsung menampilkan 100% & is_balance_sufficient=true
        $this->getJson('/api/savings-goals')
            ->assertStatus(200)
            ->assertJsonFragment([
                'id' => $wishlistId,
                'progress_percentage' => 100,
                'is_balance_sufficient' => true,
            ]);

        // Konfirmasi jadi beli -> wallet Wishlist & SavingsGoal Wishlist sama-sama berkurang jadi 0
        $this->postJson("/api/wishlists/{$wishlistId}/confirm-purchase", [
            'purchased' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'bought');

        $this->assertDatabaseHas('wallets', ['id' => $this->wishlistWallet->id, 'balance' => 0]);
        $this->assertDatabaseHas('savings_goals', ['id' => $savingsGoalId, 'current_amount' => 0]);
    }
}
