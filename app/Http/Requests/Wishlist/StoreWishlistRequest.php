<?php

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('purchase_url')) {
            $url = trim((string) $this->input('purchase_url'));
            if ($url !== '' && ! preg_match('/^https?:\/\//i', $url)) {
                $this->merge(['purchase_url' => 'https://'.$url]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $userId = $this->user('api')?->id;

        return [
            'item_name' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'in:Barang,Non Barang'],
            'purchase_url' => ['nullable', 'url', 'max:2048'],
            'price' => ['required_without:target_budget', 'nullable', 'numeric', 'min:1'],
            'target_budget' => ['required_without:price', 'nullable', 'numeric', 'min:1'],
            'delay_days' => ['nullable', 'integer', 'min:7', 'max:365'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'savings_goal_id' => [
                'nullable',
                'uuid',
                Rule::exists('savings_goals', 'id')
                    ->where('user_id', $userId),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'item_name.required' => 'Nama wishlist wajib diisi.',
            'item_name.max' => 'Nama wishlist maksimal 200 karakter.',
            'category.required' => 'Kategori wishlist wajib dipilih.',
            'category.in' => 'Kategori wishlist harus Barang atau Non Barang.',
            'purchase_url.url' => 'Format link pembelian tidak valid.',
            'price.required_without' => 'Target budget wajib diisi.',
            'price.numeric' => 'Target budget harus berupa angka.',
            'price.min' => 'Target budget minimal 1.',
            'target_budget.required_without' => 'Target budget wajib diisi.',
            'target_budget.numeric' => 'Target budget harus berupa angka.',
            'target_budget.min' => 'Target budget minimal 1.',
            'delay_days.integer' => 'Masa tunda harus berupa angka bulat.',
            'delay_days.min' => 'Masa Tunda minimal 7 Hari!',
            'delay_days.max' => 'Masa tunda maksimal 365 hari.',
            'savings_goal_id.exists' => 'Target tabungan tidak ditemukan.',
        ];
    }
}
