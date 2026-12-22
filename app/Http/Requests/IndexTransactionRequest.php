<?php

namespace App\Http\Requests;

use illuminate\Fooundation\Http\FormRequest;

class IndexTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
        'type' => $request->query('type'),
        'search' => $request->query('search'),
        ];
    }

    public function messages(): array
    {
        return [
            'type.in' => 'Jenis transaksi harus income atau expense.',
            'search.max' => 'Pencarian maksimal 100 karakter.',
        ];
    }
}
