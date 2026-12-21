<?php

namespace App\Notifications;

use App\Models\Wishlist;

class WishlistBalanceSufficient extends BaseNotification
{
    public function __construct(public Wishlist $wishlist) {}

    protected function type(): string
    {
        return 'wishlist_balance_sufficient';
    }

    protected function title(object $notifiable): string
    {
        return 'Saldo Sudah Cukup';
    }

    protected function message(object $notifiable): string
    {
        return "Saldo kamu udah cukup nih buat checkout “{$this->wishlist->item_name}”. Checkout sekarang!";
    }

    protected function payload(object $notifiable): array
    {
        return [
            'wishlist_id' => $this->wishlist->id,
            'item_name' => $this->wishlist->item_name,
            'price' => (float) $this->wishlist->price,
        ];
    }

    protected function fcmData(object $notifiable): array
    {
        return ['wishlist_id' => $this->wishlist->id];
    }
}
