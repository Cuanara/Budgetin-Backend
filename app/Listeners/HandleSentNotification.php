<?php

namespace App\Listeners;

use App\Jobs\RetryNotificationDelivery;
use App\Notifications\BaseNotification;
use App\Repositories\Contracts\UserDeviceTokenRepositoryInterface;
use App\Services\NotificationDeliveryService;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Collection;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use NotificationChannels\Fcm\FcmChannel;

class HandleSentNotification
{
    /**
     * Create the event listener.
     */
   public function __construct(
        private readonly NotificationDeliveryService $deliveryService,
        private readonly UserDeviceTokenRepositoryInterface $deviceTokenRepository,
    ) {}

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== FcmChannel::class) {
            return;
        }

        if (! $event->response instanceof Collection) {
            return;
        }

        if (! $event->notification instanceof BaseNotification) {
            return;
        }

        $payload = $event->notification->retryPayload(
            $event->notifiable,
        );

        foreach ($event->response as $report) {
            if (! $report instanceof MulticastSendReport) {
                continue;
            }

            foreach ($report->getItems() as $item) {
                if ($item->target()->type() !== MessageTarget::TOKEN) {
                    continue;
                }

                $token = $item->target()->value();

                $deviceToken = $this->deviceTokenRepository
                    ->findBy('token', $token);

                if (! $deviceToken) {
                    continue;
                }

                $success = $item->isSuccess();

                $errorMessage = $item->error()?->getMessage();
                    $invalidToken = (
                        $item->messageTargetWasInvalid()
                        || $item->messageWasSentToUnknownToken()
                    );

                $response = [
                    'success' => $success,
                    'target_type' => $item->target()->type(),
                    'result' => $item->result(),
                    'error' => $errorMessage,
                ];

                $delivery = $this->deliveryService->recordDeliveryResult(
                    (string) $event->notification->id,
                    (string) $deviceToken->id,
                    $event->notification::class,
                    $success,
                    $errorMessage,
                    $response,
                    ! $invalidToken,
                );

              $invalidToken = (
                    $item->messageTargetWasInvalid()
                    || $item->messageWasSentToUnknownToken()
                );

                if ($invalidToken) {
                    $this->deviceTokenRepository->deleteByToken($token);
                    continue;
                }

                if (
                    ! $success
                    && $delivery->next_retry_at !== null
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
}
