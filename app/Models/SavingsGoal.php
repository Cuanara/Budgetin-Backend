<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class SavingsGoal extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'savings_goals';

    protected $fillable = [
        'name',
        'target_amount',
        'current_amount',
        'target_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'target_amount' => 'decimal:2',
            'current_amount' => 'decimal:2',
            'target_date' => 'date',
        ];
    }

    /**
     * Pemilik savings goal = pemilik wishlist-nya.
     *
     * @return HasOneThrough<User, Wishlist, $this>
     */
    public function user(): HasOneThrough
    {
        return $this->hasOneThrough(
            User::class,
            Wishlist::class,
            'savings_goal_id', // wishlists.savings_goal_id
            'id',              // users.id
            'id',              // savings_goals.id
            'user_id'          // wishlists.user_id
        );
    }

    /**
     * @return HasMany<SavingsDeposit, $this>
     */
    public function deposits(): HasMany
    {
        return $this->hasMany(SavingsDeposit::class, 'savings_goal_id');
    }

    /**
     * @return HasMany<Wishlist, $this>
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /**
     * Hanya savings goal yang terhubung ke wishlist milik user tertentu.
     *
     * @param  Builder<SavingsGoal>  $query
     */
    public function scopeOwnedBy(Builder $query, string $userId): void
    {
        $query->whereIn(
            'id',
            Wishlist::query()->select('savings_goal_id')->where('user_id', $userId)
        );
    }
}
