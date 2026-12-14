<?php

namespace App\Jobs;

use App\Repositories\Contracts\NotificationDeliveryRepositoryInterface;
use App\Repositories\Contracts\UserDeviceTokenRepositoryInterface;
use App\Services\NotificationDeliveryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Kreait\Firebase\Contract\Messaging;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;
use Throwable;

class RetryNotificationDelivery implements ShouldQueue
{
    use Queueable;

    /**
     * Payload notifikasi dibawa oleh Job,
     * sehingga tidak perlu menambah kolom database.
     */
    public function __construct(
        public string $deliveryId,
        public array $payload,
    ) {}

    /**
     * Menjalankan ulang pengiriman notifikasi FCM.
     */
    public function handle(
        NotificationDeliveryRepositoryInterface $deliveryRepository,
        NotificationDeliveryService $deliveryService,
        UserDeviceTokenRepositoryInterface $deviceTokenRepository,
        Messaging $messaging,
    ): void {
        $delivery = $deliveryRepository->findWithDeviceToken(
            $this->deliveryId,
        );

        if (! $delivery || ! $deliveryService->canRetry($delivery)) {
            return;
        }

        $deviceToken = $delivery->deviceToken;

        if (! $deviceToken || empty($deviceToken->token)) {
            return;
        }

        $attempt = $deliveryService->startAttempt($delivery);

        try {
            $message = (new FcmMessage(
                notification: new FcmNotification(
                    title: $this->payload['title'],
                    body: $this->payload['body'],
                ),
            ))->data($this->payload['data']);

            $report = $messaging->sendMulticast(
                $message,
                [$deviceToken->token],
            );

            $item = collect($report->getItems())->first();

            $success = $item !== null && $item->isSuccess();

            $errorMessage = $item?->error()?->getMessage();

            $response = [
                'success' => $success,
                'result' => $item?->result(),
                'error' => $errorMessage,
            ];
            $invalidToken = $item !== null && (
                $item->messageTargetWasInvalid()
                || $item->messageWasSentToUnknownToken()
            );

            $deliveryService->finishAttempt(
                $delivery,
                $attempt,
                $success,
                $errorMessage,
                $response,
                ! $invalidToken,
            );

            if (
                $item !== null
                && (
                    $item->messageTargetWasInvalid()
                    || $item->messageWasSentToUnknownToken()
                )
            ) {
                if($invalidToken) {
                      $deviceTokenRepository->deleteByToken(
                    $deviceToken->token,
                );
                }
            }
        } catch (Throwable $exception) {
            $deliveryService->finishAttempt(
                $delivery,
                $attempt,
                false,
                $exception->getMessage(),
                [
                    'success' => false,
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                ],
            );
        }

        $delivery = $deliveryRepository->findWithDeviceToken(
            $this->deliveryId,
        );

        if (
            $delivery
            && $delivery->status === 'failed'
            && $delivery->next_retry_at !== null
            && $delivery->attempts < $delivery->max_attempts
        ) {
            self::dispatch(
                $this->deliveryId,
                $this->payload,
            )->delay($delivery->next_retry_at);
        }
    }
}
