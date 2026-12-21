<?php

namespace App\Http\Requests\Budget;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProcessRolloverRequest extends FormRequest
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
        $userId = $this->user('api')?->id;

        return [
            'source_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'source_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'target_type' => [
                'required',
                'string',
                'in:next_month_budget,savings_goal,wishlist,emergency_fund,skip',
            ],
            'savings_goal_id' => [
                'nullable',
                'uuid',
                Rule::exists('savings_goals', 'id')->where('user_id', $userId),
            ],
            'wishlist_id' => [
                'nullable',
                'uuid',
                Rule::exists('wishlists', 'id')->where('user_id', $userId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_type.required' => 'Tujuan pengalokasian sisa budget wajib dipilih.',
            'target_type.in' => 'Tujuan pengalokasian harus salah satu dari: next_month_budget, savings_goal, wishlist, emergency_fund, skip.',
            'savings_goal_id.exists' => 'Target tabungan tidak ditemukan.',
            'wishlist_id.exists' => 'Wishlist tidak ditemukan.',
        ];
    }
}