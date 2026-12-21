<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property float|null $wishlist_wallet_balance
 */
class Wishlist extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'wishlists';

    protected $fillable = [
        'user_id',
        'savings_goal_id',
        'item_name',
        'category',
        'purchase_url',
        'price',
        'saved_amount',
        'delay_days',
        'paused_remaining_days',
        'delay_until',
        'notes',
        'status',
        'in_savings',
        'notify_when_sufficient',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'saved_amount' => 'decimal:2',
            'delay_days' => 'integer',
            'paused_remaining_days' => 'integer',
            'delay_until' => 'date',
            'in_savings' => 'boolean',
            'notify_when_sufficient' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<SavingsGoal, $this>
     */
    public function savingsGoal(): BelongsTo
    {
        return $this->belongsTo(SavingsGoal::class);
    }
}
