<?php

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;

class UnarchiveWishlistRequest extends FormRequest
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
            'delay_days' => ['nullable', 'integer', 'min:7', 'max:365'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'delay_days.integer' => 'Masa tunda harus berupa angka bulat.',
            'delay_days.min' => 'Masa tunda minimal 7 hari.',
            'delay_days.max' => 'Masa tunda maksimal 365 hari.',
        ];
    }
}
