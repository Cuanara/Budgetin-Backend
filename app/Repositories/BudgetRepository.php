<?php

namespace App\Repositories;

use App\Exceptions\BudgetException;
use App\Models\Budget;
use App\Models\BudgetAllocation;
use App\Models\Category;
use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\Wishlist;
use App\Repositories\Contracts\BudgetRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class BudgetRepository extends BaseRepository implements BudgetRepositoryInterface
{
    protected function model(): string
    {
        return Budget::class;
    }

    /**
     * Query target tabungan milik user (mendukung user_id langsung maupun data lama dengan user_id NULL).
     *
     * @return Builder<SavingsGoal>
     */
    protected function ownedSavingsGoalsQuery(string $userId): Builder
    {
        return SavingsGoal::query()->where(function (Builder $query) use ($userId): void {
            $query->where('user_id', $userId)
                ->orWhere(function (Builder $legacy) use ($userId): void {
                    $legacy->whereNull('user_id')
                        ->where(function (Builder $rel) use ($userId): void {
                            $rel->whereHas('wishlists', fn (Builder $wq) => $wq->where('user_id', $userId))
                                ->orWhereHas('deposits.wallet', fn (Builder $dq) => $dq->where('user_id', $userId));
                        });
                });
        });
    }

    protected function getMainWalletBalance(string $userId): float
    {
        $wallet = Wallet::where('user_id', $userId)
            ->where('name', 'Main Wallet')
            ->first();

        if (! $wallet) {
            $wallet = Wallet::where('user_id', $userId)
                ->where('name', '!=', WishlistRepository::WISHLIST_WALLET_NAME)
                ->orderBy('created_at')
                ->first();
        }

        return $wallet ? (float) $wallet->balance : 0.0;
    }

    public function getOrCreateBudget(string $userId, int $month, int $year): Budget
    {
        $mainWalletBalance = $this->getMainWalletBalance($userId);
        $prevDate = Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')->subMonth();
        $prevRolloverAmount = (float) Budget::where('user_id', $userId)
            ->where('month', (int) $prevDate->month)
            ->where('year', (int) $prevDate->year)
            ->where('rollover_target', 'next_month_budget')
            ->value('rollover_amount');

        $expectedTotalIncome = $mainWalletBalance + $prevRolloverAmount;

        $budget = Budget::where('user_id', $userId)
            ->where('month', $month)
            ->where('year', $year)
            ->first();

        if (! $budget) {
            $budget = Budget::create([
                'user_id' => $userId,
                'month' => $month,
                'year' => $year,
                'total_income' => $expectedTotalIncome,
            ]);
        } elseif ((float) $budget->total_income !== $expectedTotalIncome) {
            $budget->total_income = $expectedTotalIncome;
            $budget->save();
        }

        return $budget;
    }

    public function getBudgetWithAllocations(string $userId, int $month, int $year): Budget
    {
        $budget = $this->getOrCreateBudget($userId, $month, $year);
        $mainWalletBalance = (float) $budget->total_income;

        $budget->load(['allocations.category']);

        foreach ($budget->allocations as $allocation) {
            $spent = 0;

            if ($allocation->category_id) {
                $spent = (float) Transaction::whereHas('wallet', fn ($q) => $q->where('user_id', $userId))
                    ->where('source', 'budget')
                    ->where('type', 'expense')
                    ->where('category_id', $allocation->category_id)
                    ->whereYear('transaction_date', $year)
                    ->whereMonth('transaction_date', $month)
                    ->sum('amount');
            }

            $allocation->spent_amount = $spent;
            $allocation->allocated_amount =
                ((float) $allocation->percentage / 100) * $mainWalletBalance;
        }

        return $budget;
    }

    public function addAllocation(string $userId, array $data): BudgetAllocation
    {
        return DB::transaction(function () use ($userId, $data) {
            $month = isset($data['month'])
                ? (int) $data['month']
                : (int) now()->format('n');

            $year = isset($data['year'])
                ? (int) $data['year']
                : (int) now()->format('Y');

            $budget = $this->getOrCreateBudget($userId, $month, $year);

            $categoryId = $data['category_id'] ?? null;

            if (! $categoryId && ! empty($data['name'])) {
                $category = Category::where('name', $data['name'])->first();

                if (! $category) {
                    $category = Category::create([
                        'name' => $data['name'],
                        'type' => 'expense',
                        'color' => '#10B981',
                    ]);
                }

                $categoryId = $category->id;
            }

            if ($categoryId) {
                $exists = BudgetAllocation::where('budget_id', $budget->id)
                    ->where('category_id', $categoryId)
                    ->exists();

                if ($exists) {
                    throw new BudgetException(
                        'Kategori ini sudah ada dalam alokasi budget bulan ini.',
                        422
                    );
                }
            }

            // Hitung total persentase yang sudah dialokasikan.
            $currentTotal = (float) BudgetAllocation::where('budget_id', $budget->id)
                ->sum('percentage');

            $newPercentage = (float) $data['percentage'];

            // Pastikan total alokasi sebelumnya tidak melebihi 100%.
            if ($currentTotal > 100) {
                throw new BudgetException(
                    'Total alokasi budget sudah melebihi 100%.',
                    422
                );
            }

            // Hitung persentase yang belum dialokasikan.
            $availablePercentage = max(0, 100 - $currentTotal);

            // Gunakan jatah yang belum dialokasikan terlebih dahulu.
            $remainingPercentage = max(
                0,
                $newPercentage - $availablePercentage
            );

            // Kategori sumber hanya diperlukan jika jatah kosong tidak mencukupi.
            if ($remainingPercentage > 0) {
                $sourceAllocation = null;

                if (! empty($data['source_allocation_id'])) {
                    $sourceAllocation = BudgetAllocation::where(
                        'id',
                        $data['source_allocation_id']
                    )
                        ->where('budget_id', $budget->id)
                        ->lockForUpdate()
                        ->first();
                } elseif (! empty($data['source_category_id'])) {
                    $sourceAllocation = BudgetAllocation::where(
                        'category_id',
                        $data['source_category_id']
                    )
                        ->where('budget_id', $budget->id)
                        ->lockForUpdate()
                        ->first();
                }

                if (! $sourceAllocation) {
                    throw new BudgetException(
                        'Jatah budget yang belum dialokasikan tidak mencukupi. Silakan pilih kategori sumber.',
                        422
                    );
                }

                if ((float) $sourceAllocation->percentage < $remainingPercentage) {
                    throw new BudgetException(
                        'Jatah kategori sumber tidak mencukupi untuk dipotong '.$remainingPercentage.'%.',
                        422
                    );
                }

                // Kurangi kategori sumber hanya sebesar kekurangannya.
                $sourceAllocation->percentage =
                    (float) $sourceAllocation->percentage - $remainingPercentage;

                $sourceAllocation->allocated_amount =
                    ((float) $sourceAllocation->percentage / 100)
                    * (float) $budget->total_income;

                $sourceAllocation->save();
            }

            // Hitung nominal alokasi baru.
            $allocatedAmount =
                ($newPercentage / 100) * (float) $budget->total_income;

            return BudgetAllocation::create([
                'budget_id' => $budget->id,
                'category_id' => $categoryId,
                'custom_name' => $data['name'] ?? null,
                'percentage' => $newPercentage,
                'allocated_amount' => $allocatedAmount,
            ]);
        });
    }

    public function deleteAllocation(string $userId, string $allocationId): bool
    {
        $allocation = BudgetAllocation::where('id', $allocationId)
            ->whereHas('budget', function ($q) use ($userId) {
                $q->where('user_id', $userId);
            })
            ->first();

        if (! $allocation) {
            throw new BudgetException(
                'Data alokasi budget tidak ditemukan.',
                404
            );
        }

        return (bool) $allocation->delete();
    }

    public function getMonthlySpentTotal(string $userId, int $month, int $year): float
    {
        return (float) Transaction::whereHas('wallet', fn ($q) => $q->where('user_id', $userId))
            ->where('source', 'budget')
            ->where('type', 'expense')
            ->whereYear('transaction_date', $year)
            ->whereMonth('transaction_date', $month)
            ->sum('amount');
    }

    /**
     * @return Collection<int, Budget>
     */
    public function getUnprocessedRolloverBudgets(int $month, int $year): Collection
    {
        return Budget::with('user')
            ->where('month', $month)
            ->where('year', $year)
            ->whereNull('rollover_processed_at')
            ->whereNull('rollover_notified_at')
            ->where('total_income', '>', 0)
            ->get();
    }

    public function claimRolloverNotification(string $budgetId): bool
    {
        return Budget::whereKey($budgetId)
            ->whereNull('rollover_notified_at')
            ->whereNull('rollover_processed_at')
            ->update(['rollover_notified_at' => Carbon::now('Asia/Jakarta')]) > 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function checkRollover(string $userId, ?int $month = null, ?int $year = null): array
    {
        $now = Carbon::now('Asia/Jakarta');
        $prevDate = ($month && $year)
            ? Carbon::createFromDate($year, $month, 1, 'Asia/Jakarta')
            : $now->copy()->startOfMonth()->subMonth();

        $prevMonth = (int) $prevDate->month;
        $prevYear = (int) $prevDate->year;

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $prevBudget = Budget::where('user_id', $userId)
            ->where('month', $prevMonth)
            ->where('year', $prevYear)
            ->first();

        $totalBudget = $prevBudget ? (float) $prevBudget->total_income : 0.0;
        $totalSpent = $prevBudget ? $this->getMonthlySpentTotal($userId, $prevMonth, $prevYear) : 0.0;
        $remainingBudget = max(0.0, $totalBudget - $totalSpent);

        $needsRollover = $prevBudget !== null
            && $prevBudget->rollover_processed_at === null
            && $remainingBudget > 0;

        $savingsOptions = $this->ownedSavingsGoalsQuery($userId)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'current_amount', 'target_amount'])
            ->map(fn (SavingsGoal $goal) => [
                'id' => $goal->id,
                'name' => $goal->name,
                'current_amount' => (float) $goal->current_amount,
                'target_amount' => (float) $goal->target_amount,
            ])
            ->values()
            ->all();

        return [
            'needs_rollover' => $needsRollover,
            'is_rollover_completed' => $prevBudget !== null && $prevBudget->rollover_processed_at !== null,
            'previous_month' => $prevMonth,
            'previous_year' => $prevYear,
            'previous_month_name' => $monthNames[$prevMonth] ?? (string) $prevMonth,
            'total_budget' => $totalBudget,
            'total_spent' => $totalSpent,
            'remaining_budget' => $remainingBudget,
            'savings_options' => $savingsOptions,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function processRollover(string $userId, array $data): array
    {
        return DB::transaction(function () use ($userId, $data) {
            $now = Carbon::now('Asia/Jakarta');
            $prevDate = $now->copy()->startOfMonth()->subMonth();

            $sourceMonth = isset($data['source_month']) ? (int) $data['source_month'] : (int) $prevDate->month;
            $sourceYear = isset($data['source_year']) ? (int) $data['source_year'] : (int) $prevDate->year;
            $targetType = (string) $data['target_type'];

            $sourceBudget = Budget::where('user_id', $userId)
                ->where('month', $sourceMonth)
                ->where('year', $sourceYear)
                ->lockForUpdate()
                ->first();

            if (! $sourceBudget) {
                throw new BudgetException('Data budget bulan sebelumnya tidak ditemukan.', 404);
            }

            if ($sourceBudget->rollover_processed_at !== null) {
                throw new BudgetException('Sisa budget periode ini sudah dialokasikan sebelumnya.', 422);
            }

            $totalSpent = $this->getMonthlySpentTotal($userId, $sourceMonth, $sourceYear);
            $remainingBudget = max(0.0, (float) $sourceBudget->total_income - $totalSpent);

            if ($targetType === 'skip') {
                $sourceBudget->rollover_processed_at = $now;
                $sourceBudget->rollover_target = 'skipped';
                $sourceBudget->rollover_amount = 0;
                $sourceBudget->save();

                return [
                    'source_month' => $sourceMonth,
                    'source_year' => $sourceYear,
                    'target_type' => 'skipped',
                    'allocated_amount' => 0.0,
                    'target_name' => null,
                ];
            }

            if ($remainingBudget <= 0) {
                throw new BudgetException('Tidak ada sisa budget yang dapat dialokasikan.', 422);
            }

            $targetName = null;

            if ($targetType === 'next_month_budget') {
                $nextDate = Carbon::createFromDate($sourceYear, $sourceMonth, 1, 'Asia/Jakarta')->addMonth();
                $nextMonth = (int) $nextDate->month;
                $nextYear = (int) $nextDate->year;

                $nextBudget = Budget::where('user_id', $userId)
                    ->where('month', $nextMonth)
                    ->where('year', $nextYear)
                    ->lockForUpdate()
                    ->first();

                if (! $nextBudget) {
                    $incomeSum = (float) Transaction::whereHas('wallet', fn ($q) => $q->where('user_id', $userId))
                        ->where('source', 'budget')
                        ->where('type', 'income')
                        ->whereYear('transaction_date', $nextYear)
                        ->whereMonth('transaction_date', $nextMonth)
                        ->sum('amount');

                    $nextBudget = Budget::create([
                        'user_id' => $userId,
                        'month' => $nextMonth,
                        'year' => $nextYear,
                        'total_income' => $incomeSum,
                    ]);
                }

                $nextBudget->total_income = (float) $nextBudget->total_income + $remainingBudget;
                $nextBudget->save();

                $nextBudget->load('allocations');
                foreach ($nextBudget->allocations as $allocation) {
                    $allocation->allocated_amount = ((float) $allocation->percentage / 100) * (float) $nextBudget->total_income;
                    $allocation->save();
                }

                $targetName = 'Budget Bulan Depan';
            } else {
                $savingsGoal = null;

                $wallet = Wallet::where('user_id', $userId)
                    ->where('name', '!=', WishlistRepository::WISHLIST_WALLET_NAME)
                    ->orderByRaw("CASE WHEN name = 'Main Wallet' THEN 0 ELSE 1 END")
                    ->orderBy('created_at')
                    ->first();

                if (! empty($data['savings_goal_id'])) {
                    $savingsGoal = $this->ownedSavingsGoalsQuery($userId)
                        ->where('id', $data['savings_goal_id'])
                        ->lockForUpdate()
                        ->first();

                    if (! $savingsGoal) {
                        throw new BudgetException('Target tabungan tidak ditemukan.', 404);
                    }
                } else {
                    $defaultGoalName = match ($targetType) {
                        'wishlist' => 'Wishlist',
                        'emergency_fund' => 'Dana Darurat',
                        default => 'Tabungan',
                    };

                    $savingsGoal = SavingsGoal::where('name', $defaultGoalName)
                        ->where('user_id', $userId)
                        ->lockForUpdate()
                        ->first();

                    if (! $savingsGoal) {
                        $savingsGoal = new SavingsGoal([
                            'name' => $defaultGoalName,
                            'target_amount' => 0,
                            'current_amount' => 0,
                            'status' => 'active',
                        ]);

                        $savingsGoal->setAttribute('user_id', $userId);
                        $savingsGoal->save();
                    }
                }

                SavingsDeposit::create([
                    'savings_goal_id' => $savingsGoal->id,
                    'wallet_id' => $wallet?->id,
                    'amount' => $remainingBudget,
                    'type' => 'deposit',
                    'deposit_date' => $now->toDateString(),
                    'notes' => "Rollover sisa budget bulan {$sourceMonth}/{$sourceYear}",
                ]);

                $savingsGoal->current_amount = (float) $savingsGoal->current_amount + $remainingBudget;
                $savingsGoal->save();

                if ($targetType === 'wishlist') {
                    $wishlistWallet = Wallet::query()
                        ->where('user_id', $userId)
                        ->where('name', WishlistRepository::WISHLIST_WALLET_NAME)
                        ->lockForUpdate()
                        ->first();

                    if ($wishlistWallet === null) {
                        Wallet::query()->create([
                            'user_id' => $userId,
                            'name' => WishlistRepository::WISHLIST_WALLET_NAME,
                            'balance' => $remainingBudget,
                        ]);
                    } else {
                        $wishlistWallet->increment('balance', $remainingBudget);
                    }
                }

                if ($targetType === 'wishlist' && ! empty($data['wishlist_id'])) {
                    $wishlist = Wishlist::where('id', $data['wishlist_id'])
                        ->where('user_id', $userId)
                        ->lockForUpdate()
                        ->first();

                    if (! $wishlist) {
                        throw new BudgetException('Wishlist tidak ditemukan.', 404);
                    }

                    if (in_array($wishlist->status, ['bought', 'cancelled'], true)) {
                        throw new BudgetException('Wishlist ini sudah dibeli atau dibatalkan.', 422);
                    }

                    $wishlist->saved_amount = (float) $wishlist->saved_amount + $remainingBudget;
                    if (
                        $wishlist->status === 'delayed'
                        && Carbon::today('Asia/Jakarta')->gte(Carbon::parse($wishlist->delay_until)->startOfDay())
                        && (float) $wishlist->saved_amount >= (float) $wishlist->price
                    ) {
                        // status diubah oleh sinkronisasi wishlist supaya notifikasi ikut terkirim
                    }
                    $wishlist->save();
                }

                $targetName = $savingsGoal->name;
            }

            $sourceBudget->rollover_processed_at = $now;
            $sourceBudget->rollover_target = $targetType;
            $sourceBudget->rollover_amount = $remainingBudget;
            $sourceBudget->save();

            return [
                'source_month' => $sourceMonth,
                'source_year' => $sourceYear,
                'target_type' => $targetType,
                'allocated_amount' => $remainingBudget,
                'target_name' => $targetName,
            ];
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRolloverHistory(string $userId): array
    {
        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return Budget::where('user_id', $userId)
            ->whereNotNull('rollover_processed_at')
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get()
            ->map(fn (Budget $budget) => [
                'id' => $budget->id,
                'month' => (int) $budget->month,
                'year' => (int) $budget->year,
                'month_name' => $monthNames[(int) $budget->month] ?? (string) $budget->month,
                'total_budget' => (float) $budget->total_income,
                'rollover_amount' => (float) $budget->rollover_amount,
                'rollover_target' => $budget->rollover_target,
                'rollover_processed_at' => $budget->rollover_processed_at?->toISOString(),
            ])
            ->values()
            ->all();
    }
}
