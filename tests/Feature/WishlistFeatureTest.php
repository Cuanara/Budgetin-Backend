<?php

namespace Tests\Feature;

use App\Models\SavingsGoal;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WishlistFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user, 'api');
    }

    public function test_create_wishlist_auto_links_wishlist_savings_goal(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 10:00:00', 'Asia/Jakarta'));

        $response = $this->postJson('/api/wishlists', [
            'item_name' => 'Keyboard Mechanical',
            'category' => 'Barang',
            'purchase_url' => 'https://tokopedia.com/keyboard',
            'price' => 1000000,
            'delay_days' => 14,
            'notes' => 'Menunggu gajian',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.item_name', 'Keyboard Mechanical')
            ->assertJsonPath('data.category', 'Barang')
            ->assertJsonPath('data.target_budget', 1000000)
            ->assertJsonPath('data.status', 'delayed')
            ->assertJsonPath('data.delay_days', 14)
            ->assertJsonPath('data.delay_until', '2026-11-15')
            ->assertJsonPath('data.remaining_days', 14);

        $this->assertDatabaseHas('savings_goals', [
            'id' => $response->json('data.savings_goal_id'),
            'name' => 'Wishlist',
            'status' => 'active',
        ]);
    }

    public function test_deposit_to_wishlist_via_tabungan_updates_both_balances(): void
    {
        $createResponse = $this->postJson('/api/wishlists', [
            'item_name' => 'Monitor 27 Inch',
            'category' => 'Barang',
            'price' => 2000000,
            'delay_days' => 7,
        ])->assertStatus(201);

        $wishlistId = $createResponse->json('data.id');
        $savingsGoalId = $createResponse->json('data.savings_goal_id');

        $depositResponse = $this->postJson("/api/savings-goals/{$savingsGoalId}/deposits", [
            'wishlist_id' => $wishlistId,
            'amount' => 750000,
            'deposit_date' => '2026-11-02',
        ]);

        $depositResponse->assertStatus(201);

        $this->assertDatabaseHas('wishlists', [
            'id' => $wishlistId,
            'saved_amount' => 750000,
        ]);

        $this->assertDatabaseHas('savings_goals', [
            'id' => $savingsGoalId,
            'current_amount' => 750000,
        ]);

        $this->assertDatabaseHas('savings_deposits', [
            'savings_goal_id' => $savingsGoalId,
            'amount' => 750000,
            'notes' => 'Setoran Wishlist: Monitor 27 Inch',
        ]);
    }

    public function test_manual_archive_pauses_countdown_and_unarchive_resumes_remaining_days(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 09:00:00', 'Asia/Jakarta'));

        $createResponse = $this->postJson('/api/wishlists', [
            'item_name' => 'Mouse Wireless',
            'category' => 'Barang',
            'price' => 500000,
            'delay_days' => 14,
        ])->assertStatus(201);

        $wishlistId = $createResponse->json('data.id');

        // 4 hari berlalu -> sisa 10 hari
        $this->travelTo(Carbon::parse('2026-11-05 09:00:00', 'Asia/Jakarta'));

        $archiveResponse = $this->postJson("/api/wishlists/{$wishlistId}/archive");
        $archiveResponse->assertStatus(200)
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.is_countdown_paused', true)
            ->assertJsonPath('data.remaining_days', 10);

        // 5 hari berlalu saat diarsip -> sisa hari tetap 10 (tidak berjalan)
        $this->travelTo(Carbon::parse('2026-11-10 09:00:00', 'Asia/Jakarta'));
        $this->getJson("/api/wishlists/{$wishlistId}")
            ->assertStatus(200)
            ->assertJsonPath('data.remaining_days', 10);

        // Unarchive -> melanjutkan sisa 10 hari dari 2026-11-10 = 2026-11-20
        $unarchiveResponse = $this->postJson("/api/wishlists/{$wishlistId}/unarchive");
        $unarchiveResponse->assertStatus(200)
            ->assertJsonPath('data.status', 'delayed')
            ->assertJsonPath('data.delay_until', '2026-11-20')
            ->assertJsonPath('data.remaining_days', 10)
            ->assertJsonPath('data.is_countdown_paused', false);
    }

    public function test_expired_wishlist_with_insufficient_balance_auto_archives_and_unarchive_restarts_initial_delay(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 09:00:00', 'Asia/Jakarta'));

        $createResponse = $this->postJson('/api/wishlists', [
            'item_name' => 'Kamera Mirrorless',
            'category' => 'Barang',
            'price' => 5000000,
            'delay_days' => 10,
        ])->assertStatus(201);

        $wishlistId = $createResponse->json('data.id');

        // Masa tunda habis pada 2026-11-11 tapi saldo masih 0
        $this->travelTo(Carbon::parse('2026-11-11 09:00:00', 'Asia/Jakarta'));

        $listResponse = $this->getJson('/api/wishlists?tab=archived');
        $listResponse->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $wishlistId)
            ->assertJsonPath('data.0.status', 'archived')
            ->assertJsonPath('data.0.remaining_days', 0);

        $wishlist = Wishlist::findOrFail($wishlistId);
        $this->assertNotNull($wishlist->archived_at);
        $this->assertNull($wishlist->paused_remaining_days);

        // Unarchive -> mengulang sesuai delay_days awal (10 hari dari 2026-11-11 = 2026-11-21)
        $this->postJson("/api/wishlists/{$wishlistId}/unarchive")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'delayed')
            ->assertJsonPath('data.delay_days', 10)
            ->assertJsonPath('data.delay_until', '2026-11-21')
            ->assertJsonPath('data.remaining_days', 10);
    }

    public function test_confirm_purchase_true_and_false_flows(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 09:00:00', 'Asia/Jakarta'));

        $w1 = $this->postJson('/api/wishlists', [
            'item_name' => 'Headphone',
            'category' => 'Barang',
            'purchase_url' => 'https://tokopedia.com/headphone',
            'price' => 1000000,
            'delay_days' => 7,
        ])->assertStatus(201)->json('data');

        $w2 = $this->postJson('/api/wishlists', [
            'item_name' => 'Sepatu Lari',
            'category' => 'Barang',
            'price' => 800000,
            'delay_days' => 7,
        ])->assertStatus(201)->json('data');

        $savingsGoalId = $w1['savings_goal_id'];

        // Setor cukup untuk keduanya
        $this->postJson("/api/savings-goals/{$savingsGoalId}/deposits", [
            'wishlist_id' => $w1['id'],
            'amount' => 1200000,
            'deposit_date' => '2026-11-02',
        ])->assertStatus(201);

        $this->postJson("/api/savings-goals/{$savingsGoalId}/deposits", [
            'wishlist_id' => $w2['id'],
            'amount' => 800000,
            'deposit_date' => '2026-11-02',
        ])->assertStatus(201);

        // Tidak boleh confirm-purchase sebelum masa tunda habis
        $this->postJson("/api/wishlists/{$w1['id']}/confirm-purchase", [
            'purchased' => true,
        ])->assertStatus(422);

        // Masa tunda habis (hari ke-7)
        $this->travelTo(Carbon::parse('2026-11-08 09:00:00', 'Asia/Jakarta'));

        // Konfirmasi jadi beli w1 -> status bought, saved_amount sisa 200.000, savings_goal sisa 1.000.000
        $this->postJson("/api/wishlists/{$w1['id']}/confirm-purchase", [
            'purchased' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'bought')
            ->assertJsonPath('data.saved_amount', 200000);

        $this->assertEquals(1000000.0, (float) SavingsGoal::findOrFail($savingsGoalId)->current_amount);

        // Konfirmasi tidak jadi beli w2 -> masuk arsip dan tidak mengubah saldo
        $this->postJson("/api/wishlists/{$w2['id']}/confirm-purchase", [
            'purchased' => false,
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'archived');
    }

    public function test_prune_expired_archived_wishlists_after_30_days(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 01:00:00', 'Asia/Jakarta'));

        $oldArchived = Wishlist::forceCreate([
            'user_id' => $this->user->id,
            'item_name' => 'Arsip Lama',
            'price' => 300000,
            'delay_days' => 7,
            'delay_until' => '2026-10-25',
            'status' => 'archived',
            'archived_at' => Carbon::parse('2026-10-31 00:00:00', 'Asia/Jakarta'), // 31 hari lalu
        ]);

        $recentArchived = Wishlist::forceCreate([
            'user_id' => $this->user->id,
            'item_name' => 'Arsip Baru',
            'price' => 300000,
            'delay_days' => 7,
            'delay_until' => '2026-11-05',
            'status' => 'archived',
            'archived_at' => Carbon::parse('2026-11-02 00:00:00', 'Asia/Jakarta'), // 29 hari lalu
        ]);

        $activeWishlist = Wishlist::forceCreate([
            'user_id' => $this->user->id,
            'item_name' => 'Masih Aktif',
            'price' => 300000,
            'delay_days' => 7,
            'delay_until' => '2026-12-05',
            'status' => 'delayed',
            'archived_at' => null,
        ]);

        $this->artisan('wishlists:prune-archived --days=30')
            ->assertSuccessful();

        $this->assertSoftDeleted('wishlists', ['id' => $oldArchived->id]);
        $this->assertNotSoftDeleted('wishlists', ['id' => $recentArchived->id]);
        $this->assertNotSoftDeleted('wishlists', ['id' => $activeWishlist->id]);
    }

    public function test_sorting_and_user_isolation(): void
    {
        $this->postJson('/api/wishlists', [
            'item_name' => 'Item Mahal',
            'category' => 'Barang',
            'price' => 2000000,
            'delay_days' => 14,
        ])->assertStatus(201);

        $cheap = $this->postJson('/api/wishlists', [
            'item_name' => 'Item Murah',
            'category' => 'Non Barang',
            'price' => 100000,
            'delay_days' => 7,
        ])->assertStatus(201)->json('data');

        $this->getJson('/api/wishlists?tab=active&sort=price_asc')
            ->assertStatus(200)
            ->assertJsonPath('data.0.item_name', 'Item Murah')
            ->assertJsonPath('data.1.item_name', 'Item Mahal');

        // User lain tidak bisa mengakses/mengarsipkan wishlist milik user ini
        $otherUser = User::factory()->create();
        $this->actingAs($otherUser, 'api');

        $this->postJson("/api/wishlists/{$cheap['id']}/archive")
            ->assertStatus(404);
    }

    public function test_category_target_budget_and_minimum_delay_validation(): void
    {
        // Masa tunda < 7 hari dan kategori invalid ditolak
        $this->postJson('/api/wishlists', [
            'item_name' => 'Liburan',
            'category' => 'Invalid',
            'target_budget' => 8000000,
            'delay_days' => 3,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['category', 'delay_days']);

        // target_budget alias + Non Barang + purchase_url tanpa https:// diterima
        $this->postJson('/api/wishlists', [
            'item_name' => 'Kursus UI/UX',
            'category' => 'Non Barang',
            'purchase_url' => 'tokopedia.com/kursus-uiux',
            'target_budget' => 8000000,
            'delay_days' => 7,
        ])->assertStatus(201)
            ->assertJsonPath('data.category', 'Non Barang')
            ->assertJsonPath('data.price', 8000000)
            ->assertJsonPath('data.target_budget', 8000000)
            ->assertJsonPath('data.purchase_url', 'https://tokopedia.com/kursus-uiux');
    }
}
