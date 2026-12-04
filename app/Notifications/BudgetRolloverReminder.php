<?php

namespace App\Notifications;

use App\Models\Budget;

class BudgetRolloverReminder extends BaseNotification
{
    public function __construct(
        public Budget $budget,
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
        $formatted = number_format($this->remainingBudget, 0, ',', '.');

        return "Periode budget bulan {$this->budget->month}/{$this->budget->year} sudah berakhir dengan sisa Rp {$formatted}. Yuk alokasikan sisa budgetmu!";
    }

    /**
     * @return array{budget_id: string, month: int, year: int, remaining_budget: float}
     */
    protected function payload(object $notifiable): array
    {
        return [
            'budget_id' => $this->budget->id,
            'month' => (int) $this->budget->month,
            'year' => (int) $this->budget->year,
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
