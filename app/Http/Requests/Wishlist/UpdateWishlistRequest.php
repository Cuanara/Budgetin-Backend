<?php

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'item_name' => ['sometimes', 'required', 'string', 'max:200'],
            'category' => ['sometimes', 'required', 'in:Barang,Non Barang'],
            'price' => ['sometimes', 'required', 'numeric', 'min:1'],
            'purchase_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'item_name.required' => 'Nama barang wajib diisi.',
            'item_name.max' => 'Nama barang maksimal 200 karakter.',
            'category.in' => 'Kategori harus Barang atau Non Barang.',
            'price.numeric' => 'Harga harus berupa angka.',
            'price.min' => 'Harga minimal 1.',
        ];
    }
}