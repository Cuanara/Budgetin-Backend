<?php

namespace App\Console\Commands;

use App\Services\BudgetService;
use Illuminate\Console\Command;

class CheckBudgetRolloverCommand extends Command
{
    protected $signature = 'budget:check-rollover {--month= : Bulan sumber (1-12)} {--year= : Tahun sumber}';

    protected $description = 'Kirim notifikasi pengingat alokasi sisa budget bulan sebelumnya pada awal bulan';

    public function handle(BudgetService $budgetService): int
    {
        $month = $this->option('month') ? (int) $this->option('month') : null;
        $year = $this->option('year') ? (int) $this->option('year') : null;

        $sent = $budgetService->notifyPendingRollovers($month, $year);

        $this->info("Notifikasi rollover budget terkirim: {$sent}");

        return self::SUCCESS;
    }
}
