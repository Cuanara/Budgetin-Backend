<?php

namespace App\Console\Commands;

use App\Services\NotificationTriggerService;
use App\Services\WishlistService;
use Illuminate\Console\Command;

class NotifyEndedWishlistDelays extends Command
{
    protected $signature = 'notify:wishlist-delay-ended';

    protected $description = 'Kirim notifikasi masa tunda berakhir dan pengingat H-1';

    public function handle(WishlistService $service, NotificationTriggerService $trigger): int
    {
        $sent = $service->notifyEndedDelays();
        $reminded = $trigger->sendDelayReminders();

        $this->info("Notifikasi terkirim: {$sent}, pengingat H-1: {$reminded}");

        return self::SUCCESS;
    }
}
