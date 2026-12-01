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
        return 'Masa Tunda Wishlist Berakhir';
    }

    protected function message(object $notifiable): string
    {
        return "Sudah {$this->wishlist->delay_days} hari sejak kamu menyimpan barang ini.";
    }

    /**
     * @return array{wishlist_id: string, item_name: string, price: float}
     */
    protected function payload(object $notifiable): array
    {
        return [
            'wishlist_id' => $this->wishlist->id,
            'item_name' => $this->wishlist->item_name,
            'price' => (float) $this->wishlist->price,
        ];
    }

    // FCM cukup kirim id saja (sama seperti versi sebelumnya)
    protected function fcmData(object $notifiable): array
    {
        return [
            'wishlist_id' => $this->wishlist->id,
        ];
    }
}
