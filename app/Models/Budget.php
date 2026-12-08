<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Budget extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'budgets';

    protected $fillable = [
        'user_id',
        'month',
        'year',
        'total_income',
        'rollover_processed_at',
        'rollover_target',
        'rollover_amount',
        'rollover_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'year' => 'integer',
            'total_income' => 'decimal:2',
            'rollover_processed_at' => 'datetime',
            'rollover_amount' => 'decimal:2',
            'rollover_notified_at' => 'datetime',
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
     * @return HasMany<BudgetAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(BudgetAllocation::class);
    }
}
