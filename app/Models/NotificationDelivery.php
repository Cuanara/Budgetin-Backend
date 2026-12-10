<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class NotificationDelivery extends Model
{
    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'notification_id',
        'user_device_token_id',
        'notification_type',
        'status',
        'attempts',
        'max_attempts',
        'next_retry_at',
        'sent_at',
        'last_error',
        'last_response',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'next_retry_at' => 'datetime',
            'sent_at' => 'datetime',
            'last_response' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (NotificationDelivery $delivery) {
            if (empty($delivery->id)) {
                $delivery->id = (string) Str::uuid();
            }
        });
    }

    public function deviceToken(): BelongsTo
    {
        return $this->belongsTo(UserDeviceToken::class, 'user_device_token_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(
            NotificationDeliveryAttempt::class,
            'notification_delivery_id'
        );
    }
}
