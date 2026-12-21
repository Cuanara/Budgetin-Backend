<?php

namespace App\Notifications;

use App\Models\Wishlist;

class WishlistDelayEnded extends BaseNotification
{
    public function __construct(public Wishlist $wishlist) {}

    protected function type(): string
    {
        return 'wishlist_delay_ended';
    }

    protected function title(object $notifiable): string
    {
        return 'Masa Tunda Berakhir';
    }

    protected function message(object $notifiable): string
    {
        return "Masa tunda untuk “{$this->wishlist->item_name}” sudah habis nih, kira kira kamu jadi tetep mau beli ga nih?";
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
