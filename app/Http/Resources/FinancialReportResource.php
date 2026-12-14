<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FinancialReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'period' => [
                'start_date' => $this['period']['start_date'],
                'end_date' => $this['period']['end_date'],
            ],
            'summary' => [
                'total_income' => $this['summary']['total_income'],
                'total_expense' => $this['summary']['total_expense'],
                'balance_difference' => $this['summary']['balance_difference'],
                'total_savings_deposit' => $this['summary']['total_savings_deposit'] ?? 0,
                'total_current_savings' => $this['summary']['total_current_savings'] ?? 0,
                'current_balance' => $this['summary']['current_balance'] ?? 0,
            ],
            'transactions' => $this['transactions'],
            'expense_by_category' => $this['expense_by_category'],
            'savings_goals' => $this['savings_goals'] ?? [],
            'savings_deposits' => $this['savings_deposits'] ?? [],
        ];
    }
}
