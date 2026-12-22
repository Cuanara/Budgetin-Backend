<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTransactionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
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
        $userId = $this->user()?->id;

        return [
            'amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'category_id' => [
                'sometimes', 'nullable', 'uuid',
                Rule::exists('categories', 'id')->where(function ($query) use ($userId) {
                    $query->where(fn ($q) => $q->where('user_id', $userId)->orWhereNull('user_id'));
                }),
            ],
            'transaction_date' => ['sometimes', 'required', 'date'],
            'description' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'Jumlah transaksi minimal 0.01.',
            'category_id.exists' => 'Kategori tidak ditemukan.',
            'transaction_date.date' => 'Format tanggal transaksi tidak valid.',
        ];
    }
}
