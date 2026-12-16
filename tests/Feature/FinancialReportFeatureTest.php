<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\SavingsDeposit;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class FinancialReportFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Wallet $wallet;

    private Category $foodCategory;

    private Category $salaryCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user, 'api');

        $this->wallet = Wallet::create([
            'user_id' => $this->user->id,
            'name' => 'Dompet Utama',
            'balance' => 3000000,
        ]);

        $this->foodCategory = Category::create([
            'name' => 'Makan',
            'type' => 'expense',
            'color' => '#10B981',
        ]);

        $this->salaryCategory = Category::create([
            'name' => 'Gaji',
            'type' => 'income',
            'color' => '#2563EB',
        ]);
    }

    public function test_user_can_fetch_financial_report_summary_and_isolates_other_users(): void
    {
        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->salaryCategory->id,
            'type' => 'income',
            'amount' => 5000000,
            'transaction_date' => '2026-12-02 09:00:00',
            'notes' => 'Gaji Desember',
        ]);

        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->foodCategory->id,
            'type' => 'expense',
            'amount' => 150000,
            'transaction_date' => '2026-12-03 12:30:00',
            'notes' => 'Makan siang',
        ]);

        // Transaksi user lain tidak boleh ikut terhitung
        $otherUser = User::factory()->create();
        $otherWallet = Wallet::create([
            'user_id' => $otherUser->id,
            'name' => 'Dompet Lain',
            'balance' => 1000000,
        ]);
        Transaction::create([
            'wallet_id' => $otherWallet->id,
            'category_id' => $this->foodCategory->id,
            'type' => 'expense',
            'amount' => 999000,
            'transaction_date' => '2026-12-04 12:00:00',
            'notes' => 'Belanja user lain',
        ]);

        $savingsGoal = SavingsGoal::create([
            'name' => 'Dana Darurat',
            'target_amount' => 2000000,
            'current_amount' => 500000,
            'status' => 'active',
        ]);

        SavingsDeposit::create([
            'savings_goal_id' => $savingsGoal->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 300000,
            'deposit_date' => '2026-12-06',
            'notes' => 'Setor dana darurat',
        ]);

        $response = $this->getJson('/api/financial-reports?start_date=2026-12-01&end_date=2026-12-10');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.summary.total_income', 5000000)
            ->assertJsonPath('data.summary.total_expense', 150000)
            ->assertJsonPath('data.summary.balance_difference', 4850000)
            ->assertJsonPath('data.summary.total_savings_deposit', 300000)
            ->assertJsonPath('data.summary.total_current_savings', 500000)
            ->assertJsonPath('data.summary.current_balance', 3000000)
            ->assertJsonCount(2, 'data.transactions')
            ->assertJsonCount(1, 'data.expense_by_category')
            ->assertJsonCount(1, 'data.savings_goals')
            ->assertJsonCount(1, 'data.savings_deposits');
    }

    public function test_user_can_export_financial_report_as_valid_xlsx_file(): void
    {
        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->salaryCategory->id,
            'type' => 'income',
            'amount' => 4000000,
            'transaction_date' => '2026-12-01 08:00:00',
            'notes' => 'Gaji Bulanan',
        ]);

        Transaction::create([
            'wallet_id' => $this->wallet->id,
            'category_id' => $this->foodCategory->id,
            'type' => 'expense',
            'amount' => 75000,
            'transaction_date' => '2026-12-05 18:00:00',
            'notes' => 'Makan malam',
        ]);

        $savingsGoal = SavingsGoal::create([
            'name' => 'Dana Darurat',
            'target_amount' => 2000000,
            'current_amount' => 500000,
            'status' => 'active',
        ]);

        SavingsDeposit::create([
            'savings_goal_id' => $savingsGoal->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 250000,
            'deposit_date' => '2026-12-07',
            'notes' => 'Nabung mingguan',
        ]);

        $response = $this->get('/api/financial-reports/export?start_date=2026-12-01&end_date=2026-12-10');

        $response->assertStatus(200);
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString(
            'laporan-keuangan-2026-12-01-sampai-2026-12-10.xlsx',
            (string) $response->headers->get('Content-Disposition')
        );

        $binary = (string) $response->getContent();
        $this->assertNotEmpty($binary);

        $tmpFile = tempnam(sys_get_temp_dir(), 'budgetin_xlsx_');
        $this->assertIsString($tmpFile);

        try {
            file_put_contents($tmpFile, $binary);
            $spreadsheet = IOFactory::load($tmpFile);
            $sheet = $spreadsheet->getActiveSheet();

            $this->assertSame('LAPORAN KEUANGAN BUDGETIN', $sheet->getCell('A1')->getValue());
            $this->assertSame('2026-12-01 - 2026-12-10', $sheet->getCell('B2')->getValue());
            $this->assertEquals(4000000, (float) $sheet->getCell('B5')->getValue());
            $this->assertEquals(75000, (float) $sheet->getCell('B6')->getValue());
            $this->assertEquals(3925000, (float) $sheet->getCell('B7')->getValue());
            $this->assertEquals(250000, (float) $sheet->getCell('B8')->getValue());
            $this->assertEquals(500000, (float) $sheet->getCell('B9')->getValue());
            $this->assertEquals(3000000, (float) $sheet->getCell('B10')->getValue());

            $allCells = json_encode($sheet->toArray());
            $this->assertIsString($allCells);
            $this->assertStringContainsString('Ringkasan Target Tabungan', $allCells);
            $this->assertStringContainsString('Rincian Setoran Tabungan', $allCells);
            $this->assertStringContainsString('Dana Darurat', $allCells);
            $this->assertStringContainsString('Nabung mingguan', $allCells);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_export_succeeds_even_when_no_transactions_exist_in_period(): void
    {
        $response = $this->get('/api/financial-reports/export?start_date=2026-01-01&end_date=2026-01-31');

        $response->assertStatus(200);
        $binary = (string) $response->getContent();
        $this->assertNotEmpty($binary);

        $tmpFile = tempnam(sys_get_temp_dir(), 'budgetin_empty_xlsx_');
        $this->assertIsString($tmpFile);

        try {
            file_put_contents($tmpFile, $binary);
            $sheet = IOFactory::load($tmpFile)->getActiveSheet();

            $this->assertNotNull($sheet->getCell('B5')->getValue());
            $this->assertEquals(0, (float) $sheet->getCell('B5')->getValue());
            $this->assertNotNull($sheet->getCell('B6')->getValue());
            $this->assertEquals(3000000, (float) $sheet->getCell('B10')->getValue());
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_export_returns_422_when_date_range_is_invalid(): void
    {
        $this->getJson('/api/financial-reports/export?start_date=2026-12-15&end_date=2026-12-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['end_date']);
    }

    public function test_optimized_report_minimizes_database_queries_and_handles_large_dataset_accurately(): void
    {
        $transportCategory = Category::create([
            'name' => 'Transportasi',
            'type' => 'expense',
            'color' => '#F59E0B',
        ]);

        // Buat 120 transaksi dalam periode yang sama (40 pemasukan + 80 pengeluaran di 2 kategori)
        for ($i = 1; $i <= 40; $i++) {
            Transaction::create([
                'wallet_id' => $this->wallet->id,
                'category_id' => $this->salaryCategory->id,
                'type' => 'income',
                'amount' => 100000,
                'transaction_date' => '2026-12-'.str_pad((string) (($i % 28) + 1), 2, '0', STR_PAD_LEFT),
                'notes' => "Pemasukan #{$i}",
            ]);
        }

        for ($i = 1; $i <= 50; $i++) {
            Transaction::create([
                'wallet_id' => $this->wallet->id,
                'category_id' => $this->foodCategory->id,
                'type' => 'expense',
                'amount' => 20000,
                'transaction_date' => '2026-12-'.str_pad((string) (($i % 28) + 1), 2, '0', STR_PAD_LEFT),
                'notes' => "Makan #{$i}",
            ]);
        }

        for ($i = 1; $i <= 30; $i++) {
            Transaction::create([
                'wallet_id' => $this->wallet->id,
                'category_id' => $transportCategory->id,
                'type' => 'expense',
                'amount' => 15000,
                'transaction_date' => '2026-12-'.str_pad((string) (($i % 28) + 1), 2, '0', STR_PAD_LEFT),
                'notes' => "Transport #{$i}",
            ]);
        }

        $savingsGoal = SavingsGoal::create([
            'name' => 'Dana Darurat',
            'target_amount' => 5000000,
            'current_amount' => 750000,
            'status' => 'active',
        ]);

        SavingsDeposit::create([
            'savings_goal_id' => $savingsGoal->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 250000,
            'deposit_date' => '2026-12-10',
            'notes' => 'Setoran Desember',
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->get('/api/financial-reports/export?start_date=2026-12-01&end_date=2026-12-31');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertStatus(200);

        // Sebelum optimasi ~10+ query berulang; setelah single-pass <= 7 query (wallets, transactions, categories eager load, deposits, savings_goals eager load, savings_goals list)
        $this->assertLessThanOrEqual(7, count($queries));

        $binary = (string) $response->getContent();
        $tmpFile = tempnam(sys_get_temp_dir(), 'budgetin_large_xlsx_');
        $this->assertIsString($tmpFile);

        try {
            file_put_contents($tmpFile, $binary);
            $sheet = IOFactory::load($tmpFile)->getActiveSheet();

            // 40 * 100.000 = 4.000.000 pemasukan
            $this->assertEquals(4000000, (float) $sheet->getCell('B5')->getValue());
            // (50 * 20.000) + (30 * 15.000) = 1.450.000 pengeluaran
            $this->assertEquals(1450000, (float) $sheet->getCell('B6')->getValue());
            // Selisih = 2.550.000
            $this->assertEquals(2550000, (float) $sheet->getCell('B7')->getValue());
            // Setoran periode = 250.000, saldo tabungan = 750.000, sisa saldo = 3.000.000
            $this->assertEquals(250000, (float) $sheet->getCell('B8')->getValue());
            $this->assertEquals(750000, (float) $sheet->getCell('B9')->getValue());
            $this->assertEquals(3000000, (float) $sheet->getCell('B10')->getValue());

            // Urutan pengeluaran per kategori terbesar ke terkecil: Makan (1.000.000) lalu Transportasi (450.000)
            $this->assertSame('Makan', $sheet->getCell('E6')->getValue());
            $this->assertEquals(1000000, (float) $sheet->getCell('F6')->getValue());
            $this->assertSame('Transportasi', $sheet->getCell('E7')->getValue());
            $this->assertEquals(450000, (float) $sheet->getCell('F7')->getValue());
        } finally {
            @unlink($tmpFile);
        }
    }
}
