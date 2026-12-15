<?php

namespace App\Http\Resources;

use App\Models\Wishlist;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Wishlist
 */
class WishlistResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $price = (float) $this->price;
        $walletBalance = (float) ($this->wishlist_wallet_balance ?? $this->saved_amount ?? 0);
        $shortfall = max(0.0, $price - $walletBalance);
        $remainingAfterPurchase = max(0.0, $walletBalance - $price);
        $isBalanceSufficient = $walletBalance >= $price;
        $progressPercentage = $this->status === 'bought'
            ? 100.0
            : ($price > 0 ? min(100.0, round(($walletBalance / $price) * 100, 1)) : 0.0);

        $delayUntil = Carbon::parse($this->delay_until);
        $delayDays = max(1, (int) $this->delay_days);

        if ($this->status === 'archived') {
            $remainingDays = (int) ($this->paused_remaining_days ?? 0);
        } elseif ($this->status === 'bought' || $this->status === 'pending_decision') {
            $remainingDays = 0;
        } else {
            $remainingDays = max(0, (int) Carbon::today('Asia/Jakarta')->diffInDays($delayUntil->copy()->startOfDay(), false));
        }

        $statusLabel = match ($this->status) {
            'bought' => 'Tercapai',
            'pending_decision' => 'Masa Tunda Selesai',
            'archived' => 'Diarsipkan',
            default => "Masa Tunda Sisa {$remainingDays} Hari",
        };

        $suggestedDays = $shortfall > 0 ? max($delayDays, 30) : 0;
        $suggestedDailyAmount = $shortfall > 0 && $suggestedDays > 0
            ? ceil($shortfall / $suggestedDays)
            : 0.0;

        $archivedAt = $this->archived_at !== null
            ? Carbon::parse($this->archived_at)->timezone('Asia/Jakarta')
            : null;
        $autoDeleteAt = ($this->status === 'archived' && $archivedAt !== null)
            ? $archivedAt->copy()->addDays(30)
            : null;
        $daysUntilAutoDelete = $autoDeleteAt !== null
            ? max(0, (int) Carbon::today('Asia/Jakarta')->diffInDays($autoDeleteAt->copy()->startOfDay(), false))
            : null;

        return [
            'id' => $this->id,
            'savings_goal_id' => $this->savings_goal_id,
            'item_name' => $this->item_name,
            'category' => $this->category ?? 'Barang',
            'purchase_url' => $this->purchase_url,
            'price' => $price,
            'target_budget' => $price,
            'wishlist_wallet_balance' => $walletBalance,
            'saved_amount' => $walletBalance,
            'remaining_amount' => $shortfall,
            'shortfall' => $shortfall,
            'remaining_after_purchase' => $remainingAfterPurchase,
            'is_balance_sufficient' => $isBalanceSufficient,
            'progress_percentage' => $progressPercentage,
            'daily_saving_suggestion' => [
                'daily_amount' => (float) $suggestedDailyAmount,
                'days' => $suggestedDays,
            ],
            'delay_days' => (int) $this->delay_days,
            'delay_until' => $delayUntil->format('Y-m-d'),
            'remaining_days' => $remainingDays,
            'is_countdown_paused' => $this->status === 'archived',
            'is_ready_to_decide' => $this->status === 'pending_decision',
            'in_savings' => (bool) $this->in_savings,
            'notify_when_sufficient' => (bool) $this->notify_when_sufficient,
            'archived_at' => $archivedAt?->toISOString(),
            'auto_delete_at' => $autoDeleteAt?->format('Y-m-d'),
            'days_until_auto_delete' => $daysUntilAutoDelete,
            'notes' => $this->notes,
            'status' => $this->status,
            'status_label' => $statusLabel,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
