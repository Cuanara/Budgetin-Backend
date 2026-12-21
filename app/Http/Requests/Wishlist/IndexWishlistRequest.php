<?php

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;

class IndexWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tab' => ['nullable', 'string', 'in:active,archived,bought'],
            'sort' => ['nullable', 'string', 'in:latest,oldest,price_asc,price_desc,delay_asc,delay_desc,progress_desc'],
            'category' => ['nullable', 'string', 'in:Barang,Non Barang'],
            'search' => ['nullable', 'string', 'max:150'],
            'filter' => ['nullable', 'string', 'in:delay_not_ended,delay_ended,achieved,not_achieved'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tab.in' => 'Filter tab harus salah satu dari: active, archived, bought.',
            'sort.in' => 'Parameter sort tidak valid.',
            'category.in' => 'Kategori wishlist harus Barang atau Non Barang.',
            'search.max' => 'Kata kunci pencarian maksimal 150 karakter.',
            'filter.in' => 'Filter status harus salah satu dari: delay_not_ended, delay_ended, achieved, not_achieved.',
        ];
    }
}
