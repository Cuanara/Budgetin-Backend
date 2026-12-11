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

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'category_id' => [
                'required',
                'uuid',
                Rule::exists('categories', 'id')
                    ->where(fn ($query) => $query
                        ->whereNull('user_id')
                        ->orWhere('user_id', $this->user()->id)
                    ),
            ],
            'wallet_id' => [
                'nullable',
                'uuid',
                'exists:wallets,id',
            ],
            'savings_goal_id' => [
                'nullable',
                'uuid',
                'exists:savings_goals,id',
            ],
            'type' => [
                'required',
                'in:income,expense',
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
            'category_id.exists' => 'Kategori tidak ditemukan.',
            'category_id.required' => 'Kategori wajib diisi.',
            'wallet_id.exists' => 'Dompet tidak ditemukan.',
            'savings_goal_id.exists' => 'Target tabungan tidak ditemukan.',
            'type.required' => 'Jenis transaksi wajib diisi.',
            'type.in' => 'Jenis transaksi harus income atau expense.',
            'amount.required' => 'Jumlah transaksi wajib diisi.',
            'amount.numeric' => 'Jumlah transaksi harus berupa angka.',
            'amount.min' => 'Jumlah transaksi minimal 0.01.',
            'transaction_date.required' => 'Tanggal transaksi wajib diisi.',
            'transaction_date.date' => 'Format tanggal transaksi tidak valid.',
            'description.string' => 'Deskripsi harus berupa teks.',
            'notes.string' => 'Catatan harus berupa teks.',
        ];
    }
}
