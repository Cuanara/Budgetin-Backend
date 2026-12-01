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

    // payload yang dikirim lewat Reverb
    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    // nilai 'type' yang diterima di frontend (default-nya nama class)
    public function broadcastType(): string
    {
        return $this->type();
    }

    // isi kolom `type` di tabel notifications (default-nya nama class lengkap)
    public function databaseType(object $notifiable): string
    {
        return $this->type();
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        $data = ['type' => $this->type(), ...$this->fcmData($notifiable)];

        return (new FcmMessage(notification: new FcmNotification(
            title: $this->title($notifiable),
            body: $this->message($notifiable),
        )))->data($this->stringifyFcmData($data));
    }

    /**
     * Data FCM wajib berupa string: buang null, ubah scalar ke string,
     * array/object di-encode ke JSON.
     *
     * @param  array<string, mixed>  $data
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
