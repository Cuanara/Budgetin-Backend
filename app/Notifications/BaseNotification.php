<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

abstract class BaseNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Identitas notifikasi, dipakai untuk kolom `type` di database,
     * `type` di broadcast (Reverb), dan `type` di data FCM.
     */
    abstract protected function type(): string;

    abstract protected function title(object $notifiable): string;

    abstract protected function message(object $notifiable): string;

    /**
     * Data tambahan di luar title & message (mis. id model terkait).
     *
     * @return array<string, mixed>
     */
    protected function payload(object $notifiable): array
    {
        return [];
    }

    /**
     * Data yang dikirim ke FCM. Default-nya diambil dari payload(),
     * semua nilai otomatis diubah ke string (syarat FCM).
     * Override kalau ingin mengirim data yang berbeda.
     *
     * @return array<string, mixed>
     */
    protected function fcmData(object $notifiable): array
    {
        return $this->payload($notifiable);
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database', 'broadcast'];

        if ($notifiable instanceof User && $notifiable->userDeviceTokens()->exists()) {
            $channels[] = FcmChannel::class;
        }

        return $channels;
    }

    /**
     * Data notifikasi untuk database.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            ...$this->payload($notifiable),
            'title' => $this->title($notifiable),
            'message' => $this->message($notifiable),
        ];
    }

    /**
     * Payload untuk Reverb.
     */
    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return $this->type();
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type();
    }

    /**
     * Menyiapkan payload FCM untuk pengiriman pertama maupun retry.
     *
     * @return array{
     *     title: string,
     *     body: string,
     *     data: array<string, string>
     * }
     */
    public function retryPayload(object $notifiable): array
    {
        $data = [
            'type' => $this->type(),
            ...$this->fcmData($notifiable),
        ];

        return [
            'title' => $this->title($notifiable),
            'body' => $this->message($notifiable),
            'data' => $this->stringifyFcmData($data),
        ];
    }

    /**
     * Membentuk pesan FCM.
     */
    public function toFcm(object $notifiable): FcmMessage
    {
        $payload = $this->retryPayload($notifiable);

        return (new FcmMessage(
            notification: new FcmNotification(
                title: $payload['title'],
                body: $payload['body'],
            ),
        ))->data($payload['data']);
    }

    /**
     * Mengubah seluruh data FCM menjadi string.
     *
     * @param array<string, mixed> $data
     * @return array<string, string>
     *
     * @throws \JsonException
     */
    private function stringifyFcmData(array $data): array
    {
        return collect($data)
            ->reject(fn (mixed $value): bool => is_null($value))
            ->map(fn (mixed $value): string => match (true) {
                is_bool($value) => $value ? '1' : '0',
                is_scalar($value) => (string) $value,
                default => json_encode($value, JSON_THROW_ON_ERROR),
            })
            ->all();
    }
}