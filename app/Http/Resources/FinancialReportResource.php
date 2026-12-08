<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FinancialReportResource extends JsonResource
{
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
            ],
            'transactions' => $this['transactions'],
            'expense_by_category' => $this['expense_by_category'],
        ];
    }
}
