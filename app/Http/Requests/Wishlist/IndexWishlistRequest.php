<?php

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;

class IndexWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tab' => ['nullable', 'string', 'in:active,archived,bought'],
            'sort' => ['nullable', 'string', 'in:latest,oldest,price_asc,price_desc,delay_asc,delay_desc,progress_desc'],
        ];
    }

    public function messages(): array
    {
        return [
            'tab.in' => 'Filter tab harus salah satu dari: active, archived, bought.',
            'sort.in' => 'Parameter sort tidak valid.',
        ];
    }
}

