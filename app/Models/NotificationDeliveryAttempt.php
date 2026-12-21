<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class NotificationDeliveryAttempt extends Model
{
    use HasUuids;

    protected $fillable = [
        'notification_delivery_id',
        'attempt_number',
        'status',
        'attempted_at',
        'error_message',
        'response',
    ];

    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'attempted_at' => 'datetime',
            'response' => 'array',
        ];
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(
            NotificationDelivery::class,
            'notification_delivery_id'
        );
    }
}
