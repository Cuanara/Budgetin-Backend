<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    use HasUuids, SoftDeletes;

    protected $table = 'transactions';

    protected $fillable = [
        'wallet_id',
        'category_id',
        'savings_goal_id',
        'type',
        'source',
        'amount',
        'transaction_date',
        'notes',
        'description',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transaction_date' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Transaction $transaction) {
            if (empty($transaction->wallet_id) && ! empty($transaction->user_id)) {
                $wallet = Wallet::where('user_id', $transaction->user_id)->first();
                if ($wallet) {
                    $transaction->wallet_id = $wallet->id;
                }
            }
        });
    }

    public function getDescriptionAttribute(): ?string
    {
        return $this->attributes['notes'] ?? null;
    }

    public function setDescriptionAttribute(?string $value): void
    {
        $this->attributes['notes'] = $value;
    }

    /**
     * Pemilik transaksi = pemilik wallet.
     *
     * @return HasOneThrough<User, Wallet, $this>
     */
    public function user(): HasOneThrough
    {
        return $this->hasOneThrough(
            User::class,
            Wallet::class,
            'id',        // wallets.id
            'id',        // users.id
            'wallet_id', // transactions.wallet_id
            'user_id'    // wallets.user_id
        );
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function savingsGoal(): BelongsTo
    {
        return $this->belongsTo(SavingsGoal::class);
    }
    
    public function savingsDeposits(): HasMany
    {
        return $this->hasMany(SavingsDeposit::class, 'transaction_id');
    }
}
