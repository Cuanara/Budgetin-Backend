<?php

namespace App\Notifications;

use App\Models\Budget;

class BudgetRolloverReminder extends BaseNotification
{
    public function __construct(
        public Budget $budget,
        public float $totalSpent,
        public float $remainingBudget,
    ) {}

    protected function type(): string
    {
        return 'budget_rollover_reminder';
    }

    protected function title(object $notifiable): string
    {
        return 'Budget Bulananmu Masih Tersisa';
    }

    protected function message(object $notifiable): string
    {
        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $monthName = $monthNames[(int) $this->budget->month] ?? (string) $this->budget->month;
        $remaining = number_format($this->remainingBudget, 0, ',', '.');
        $spent = number_format($this->totalSpent, 0, ',', '.');

        return "Bulan {$monthName} sudah berakhir. Terpakai Rp {$spent}, sisa budget Rp {$remaining}. Yuk alokasikan sisa budgetmu!";
    }

    /**
     * @return array{budget_id: string, month: int, year: int, month_name: string, total_budget: float, total_spent: float, remaining_budget: float}
     */
    protected function payload(object $notifiable): array
    {
        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return [
            'budget_id' => $this->budget->id,
            'month' => (int) $this->budget->month,
            'year' => (int) $this->budget->year,
            'month_name' => $monthNames[(int) $this->budget->month] ?? (string) $this->budget->month,
            'total_budget' => (float) $this->budget->total_income,
            'total_spent' => $this->totalSpent,
            'remaining_budget' => $this->remainingBudget,
        ];
    }

    /**
     * @return array{budget_id: string}
     */
    protected function fcmData(object $notifiable): array
    {
        return [
            'budget_id' => $this->budget->id,
        ];
    }
}
