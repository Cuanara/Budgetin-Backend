<?php

namespace App\Notifications;

use App\Models\Wishlist;

class WishlistDelayReminder extends BaseNotification
{
    public function __construct(public Wishlist $wishlist) {}

    protected function type(): string
    {
        return 'wishlist_delay_reminder';
    }

    protected function title(object $notifiable): string
    {
        return 'Pengingat Masa Tunda';
    }

    protected function message(object $notifiable): string
    {
        return "Masa tunda buat check out “{$this->wishlist->item_name}” sisa 1 hari lagi nih. Masih ada waktu buat mikir lagi.";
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
