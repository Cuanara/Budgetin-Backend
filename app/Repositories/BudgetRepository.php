<?php

namespace App\Repositories;

use App\Exceptions\BudgetException;
use App\Models\Budget;
use App\Models\BudgetAllocation;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Repositories\Contracts\BudgetRepositoryInterface;
use Illuminate\Support\Facades\DB;

class BudgetRepository extends BaseRepository implements BudgetRepositoryInterface
{
    protected function model(): string
    {
        return Budget::class;
    }

    protected function getMainWalletBalance(string $userId): float
    {
        $wallet = Wallet::where('user_id', $userId)
            ->where('name', 'Main Wallet')
            ->first();

        if (! $wallet) {
            $wallet = Wallet::where('user_id', $userId)
                ->orderBy('created_at')
                ->first();
        }

        return $wallet ? (float) $wallet->balance : 0.0;
    }

    public function getOrCreateBudget(string $userId, int $month, int $year): Budget
    {
        $mainWalletBalance = $this->getMainWalletBalance($userId);

        $budget = Budget::where('user_id', $userId)
            ->where('month', $month)
            ->where('year', $year)
            ->first();

        if (! $budget) {
            $budget = Budget::create([
                'user_id' => $userId,
                'month' => $month,
                'year' => $year,
                'total_income' => $mainWalletBalance,
            ]);
        } elseif ((float) $budget->total_income !== $mainWalletBalance) {
            $budget->total_income = $mainWalletBalance;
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
                $spent = (float) Transaction::where('user_id', $userId)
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
                $category = Category::where('user_id', $userId)
                    ->where('name', $data['name'])
                    ->first();

                if (! $category) {
                    $category = Category::create([
                        'user_id' => $userId,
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

    /**
     * Check if the total allocation percentage for the given month/year exceeds 100%.
     * Returns true if within limit (<=100), false otherwise.
     */
    public function checkRollover(
        string $userId,
        ?int $month = null,
        ?int $year = null
    ): bool {
        $month = $month ?: (int) now()->format('n');
        $year = $year ?: (int) now()->format('Y');

        $budget = $this->getOrCreateBudget($userId, $month, $year);

        $total = (float) BudgetAllocation::where('budget_id', $budget->id)
            ->sum('percentage');

        return $total <= 100;
    }

    /**
     * Process rollover – ensure allocations are recalculated
     * based on current total income.
     */
    public function processRollover(string $userId, array $data): Budget
    {
        $month = $data['month'] ?? (int) now()->format('n');
        $year = $data['year'] ?? (int) now()->format('Y');

        $budget = $this->getOrCreateBudget($userId, $month, $year);

        foreach ($budget->allocations as $allocation) {
            $allocation->allocated_amount =
                ((float) $allocation->percentage / 100)
                * (float) $budget->total_income;

            $allocation->save();
        }

        return $this->getBudgetWithAllocations($userId, $month, $year);
    }
}
