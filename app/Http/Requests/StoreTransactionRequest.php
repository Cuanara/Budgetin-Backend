<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->user()->id;

        return [
            'type' => [
                'required',
                Rule::in(['income', 'expense']),
            ],

            'source' => [
                'required',
                Rule::in(['budget', 'savings']),
            ],

            'category_id' => [
                'nullable',
                'uuid',
                Rule::requiredIf(
                    fn () => $this->input('source') === 'budget'
                        && $this->input('type') === 'expense'
                ),
                Rule::exists('categories', 'id')
                    ->where(function ($query) use ($userId) {
                        $query->where('user_id', $userId)
                            ->orWhereNull('user_id');
                    }),
            ],

            'savings_goal_id' => [
                'nullable',
                'required_if:source,savings',
                'uuid',
                Rule::exists('savings_goals', 'id')
                    ->where('user_id', $userId),
            ],

            'wallet_id' => [
                'required',
                'uuid',
                Rule::exists('wallets', 'id')
                    ->where('user_id', $userId)
                    ->where('name', $this->input('source') === 'budget'
                        ? 'Main Wallet'
                        : 'Wishlist'),
            ],


            'amount' => [
                'required',
                'numeric',
                'min:0.01',
            ],

            'transaction_date' => [
                'required',
                'date',
            ],

            'description' => [
                'nullable',
                'string',
            ],

            'notes' => [
                'nullable',
                'string',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Jenis transaksi wajib diisi.',
            'type.in' => 'Jenis transaksi harus income atau expense.',
            'source.required' => 'Sumber transaksi wajib dipilih.',
            'source.in' => 'Sumber transaksi harus budget atau savings.',
            'category_id.required_if' => 'Kategori budget wajib dipilih untuk pengeluaran.',
            'category_id.exists' => 'Kategori tidak ditemukan.',
            'savings_goal_id.required_if' => 'Target tabungan wajib dipilih.',
            'savings_goal_id.exists' => 'Target tabungan tidak ditemukan atau bukan milik Anda.',
            'wallet_id.exists' => 'Dompet tidak ditemukan atau bukan milik Anda.',
            'amount.required' => 'Jumlah transaksi wajib diisi.',
            'amount.numeric' => 'Jumlah transaksi harus berupa angka.',
            'amount.min' => 'Jumlah transaksi minimal 0.01.',
            'transaction_date.required' => 'Tanggal transaksi wajib diisi.',
            'transaction_date.date' => 'Format tanggal transaksi tidak valid.',
        ];
    }
}
