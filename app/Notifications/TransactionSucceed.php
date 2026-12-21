<?php

namespace App\Notifications;

use App\Models\Transaction;

class TransactionSucceed extends BaseNotification
{
    public function __construct(public Transaction $transaction) {}

    protected function type(): string
    {
        return 'transaction_succeed';
    }

    protected function title(object $notifiable): string
    {
        return 'Transaksi Berhasil';
    }

    protected function message(object $notifiable): string
    {
        $income = $this->transaction->type === 'income';
        $savings = $this->transaction->source === 'savings';

        $jenis = $income ? 'Pemasukan' : 'Pengeluaran';
        $amount = number_format((float) $this->transaction->amount, 0, ',', '.');
        $note = $this->transaction->description ? " ( {$this->transaction->description} )" : '';
        $target = $savings ? 'Tabungan' : 'Budget bulanan';
        $action = $income ? "ditambahkan ke {$target}" : "dicatat dari {$target}";
        $saldo = $savings ? 'tabungan' : 'budget bulanan';

        return "{$jenis} Rp. {$amount}{$note} sudah {$action}. Saldo {$saldo} sudah diperbarui.";
    }

    protected function payload(object $notifiable): array
    {
        return ['transaction_id' => $this->transaction->id];
    }
}
