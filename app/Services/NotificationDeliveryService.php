<?php

namespace App\Services;

use App\Models\NotificationDelivery;
use App\Models\NotificationDeliveryAttempt;
use App\Repositories\Contracts\NotificationDeliveryAttemptRepositoryInterface;
use App\Repositories\Contracts\NotificationDeliveryRepositoryInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class NotificationDeliveryService extends BaseService
{
    public function __construct(
        NotificationDeliveryRepositoryInterface $deliveryRepository,
        private readonly NotificationDeliveryAttemptRepositoryInterface $attemptRepository,
    ) {
        parent::__construct($deliveryRepository);
    }

    public function createDelivery(array $data): NotificationDelivery
    {
        return $this->repository->create($data);
    }

    public function findOrCreateDelivery(
        string $notificationId,
        string $deviceTokenId,
        string $notificationType,
    ): NotificationDelivery {
        return $this->repository->firstOrCreateForNotification(
            $notificationId,
            $deviceTokenId,
            [
                'notification_type' => $notificationType,
                'status' => 'pending',
                'attempts' => 0,
                'max_attempts' => 3,
            ],
        );
    }

    public function startAttempt(
        NotificationDelivery $delivery,
    ): NotificationDeliveryAttempt {
        return DB::transaction(function () use ($delivery) {
            $lockedDelivery = NotificationDelivery::query()
                ->lockForUpdate()
                ->findOrFail($delivery->id);

            if (
                $lockedDelivery->status !== 'failed'
                || $lockedDelivery->attempts >= $lockedDelivery->max_attempts
                || $lockedDelivery->next_retry_at === null
                || $lockedDelivery->next_retry_at->isFuture()
            ) {
                throw new RuntimeException(
                    'Pengiriman belum memenuhi syarat untuk dicoba ulang.',
                );
            }

            $attemptNumber = $lockedDelivery->attempts + 1;

            $attempt = $this->attemptRepository->create([
                'notification_delivery_id' => $lockedDelivery->id,
                'attempt_number' => $attemptNumber,
                'status' => 'pending',
                'attempted_at' => now(),
            ]);

            $this->repository->update(
                (string) $lockedDelivery->id,
                [
                    'attempts' => $attemptNumber,
                    'status' => 'pending',
                    'next_retry_at' => null,
                ],
            );

            return $attempt;
        });
    }

    public function finishAttempt(
        NotificationDelivery $delivery,
        NotificationDeliveryAttempt $attempt,
        bool $success,
        ?string $errorMessage = null,
        ?array $response = null,
    ): void {
        DB::transaction(function () use (
            $delivery,
            $attempt,
            $success,
            $errorMessage,
            $response,
        ) {
            $lockedDelivery = NotificationDelivery::query()
                ->lockForUpdate()
                ->findOrFail($delivery->id);

            $status = $success ? 'success' : 'failed';
            $nextRetryAt = null;

            if (
                ! $success
                && $lockedDelivery->attempts < $lockedDelivery->max_attempts
            ) {
                $retryDelays = [1, 5];

                $delay = $retryDelays[$lockedDelivery->attempts - 1] ?? 5;

                $nextRetryAt = now()->addMinutes($delay);
            }

            $this->attemptRepository->update(
                (string) $attempt->id,
                [
                    'status' => $status,
                    'error_message' => $errorMessage,
                    'response' => $response,
                ],
            );

            $this->repository->update(
                (string) $lockedDelivery->id,
                [
                    'status' => $status,
                    'sent_at' => $success ? now() : null,
                    'last_error' => $errorMessage,
                    'last_response' => $response,
                    'next_retry_at' => $nextRetryAt,
                ],
            );
        });
    }

    public function recordDeliveryResult(
        string $notificationId,
        string $deviceTokenId,
        string $notificationType,
        bool $success,
        ?string $errorMessage = null,
        ?array $response = null,
    ): NotificationDelivery {
        return DB::transaction(function () use (
            $notificationId,
            $deviceTokenId,
            $notificationType,
            $success,
            $errorMessage,
            $response,
        ) {
            $delivery = $this->findOrCreateDelivery(
                $notificationId,
                $deviceTokenId,
                $notificationType,
            );

            $lockedDelivery = NotificationDelivery::query()
                ->lockForUpdate()
                ->findOrFail($delivery->id);

            // Hindari pencatatan percobaan pertama secara berulang.
            if ($lockedDelivery->attempts > 0) {
                return $lockedDelivery;
            }

            $attempt = $this->attemptRepository->create([
                'notification_delivery_id' => $lockedDelivery->id,
                'attempt_number' => 1,
                'status' => 'pending',
                'attempted_at' => now(),
            ]);

            $this->repository->update(
                (string) $lockedDelivery->id,
                ['attempts' => 1],
            );

            $this->finishAttempt(
                $lockedDelivery,
                $attempt,
                $success,
                $errorMessage,
                $response,
            );

            return $lockedDelivery->fresh();
        });
    }

    public function canRetry(NotificationDelivery $delivery): bool
    {
        $delivery->refresh();

        return $delivery->status === 'failed'
            && $delivery->attempts < $delivery->max_attempts
            && $delivery->next_retry_at !== null
            && $delivery->next_retry_at->isPast();
    }
}
