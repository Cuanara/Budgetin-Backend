<?php

namespace App\Notifications;

use App\Models\Budget;

class BudgetAlmostDepleted extends BaseNotification
{
    public function __construct(public Budget $budget, public int $percent, public float $remaining) {}

    protected function type(): string
    {
        return 'budget_almost_depleted';
    }

    protected function title(object $notifiable): string
    {
        return 'Budget Bulananmu Hampir Habis';
    }

    protected function message(object $notifiable): string
    {
        $sisa = number_format($this->remaining, 0, ',', '.');

        return "Budget bulan ini sudah terpakai {$this->percent}%. Sisa Rp{$sisa}.";
    }

    protected function payload(object $notifiable): array
    {
        return [
            'budget_id' => $this->budget->id,
            'percentage_used' => $this->percent,
            'remaining_budget' => $this->remaining,
        ];
    }
}
