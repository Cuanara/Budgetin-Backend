<?php

namespace App\Listeners;

use App\Jobs\RetryNotificationDelivery;
use App\Models\User;
use App\Notifications\BaseNotification;
use App\Services\NotificationDeliveryService;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Support\Facades\Log;
use NotificationChannels\Fcm\FcmChannel;
use Throwable;

class HandleFailedNotification
{
     public function __construct(
        private readonly NotificationDeliveryService $deliveryService,
    ) {}

    public function handle(NotificationFailed $event): void
    {
        if ($event->channel !== FcmChannel::class) {
            return;
        }

        $exception = $event->data['exception'] ?? null;

        if (! $exception instanceof Throwable) {
            return;
        }

        if (
            ! $event->notifiable instanceof User
            || ! $event->notification instanceof BaseNotification
        ) {
            return;
        }

        Log::warning('FCM notification delivery failed.', [
            'notification_id' => $event->notification->id,
            'user_id' => $event->notifiable->id,
            'error' => $exception->getMessage(),
        ]);

        $payload = $event->notification->retryPayload(
            $event->notifiable,
        );

        $deviceTokens = $event->notifiable
            ->userDeviceTokens()
            ->get();

        foreach ($deviceTokens as $deviceToken) {
            $delivery = $this->deliveryService->recordDeliveryResult(
                (string) $event->notification->id,
                (string) $deviceToken->id,
                $event->notification::class,
                false,
                $exception->getMessage(),
                [
                    'success' => false,
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                ],
            );

            if (
                $delivery->next_retry_at !== null
                && $delivery->attempts < $delivery->max_attempts
            ) {
                RetryNotificationDelivery::dispatch(
                    (string) $delivery->id,
                    $payload,
                )->delay($delivery->next_retry_at);
            }
        }
    }
}