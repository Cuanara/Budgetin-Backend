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
        return 'Transaksi Berhasil Diterima';
    }

    protected function message(object $notifiable): string
    {
        $type = $this->transaction->type === 'income' ? 'pemasukan' : 'pengeluaran';
        $amount = number_format((float) $this->transaction->amount, 0, ',', '.');

        return "Penerimaan transaksi sebesar Rp{$amount} berupa {$type}";
    }

    /**
     * @return array{transaction_id: string}
     */
    protected function payload(object $notifiable): array
    {
        return [
            'transaction_id' => $this->transaction->id,
        ];
    }
}
