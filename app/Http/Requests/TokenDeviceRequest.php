<?php

namespace App\Http\Requests;

use App\Helpers\AuthContextHelper;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TokenDeviceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return AuthContextHelper::userLogin()->check();
    }

    /**
     * Ambil user_id dari user yang login via JWT.
     * Nilai ini menimpa user_id yang mungkin dikirim dari client.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'user_id' => AuthContextHelper::userLogin()->id(),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'string'],
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['required', 'string', Rule::in(['web', 'android', 'ios'])],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => 'User tidak terautentikasi',
            'user_id.string' => 'ID user tidak valid',

            'token.required' => 'Token device wajib diisi',
            'token.string' => 'Token device harus berupa teks',
            'token.max' => 'Token device maksimal :max karakter',

            'platform.required' => 'Platform wajib diisi',
            'platform.string' => 'Platform harus berupa teks',
            'platform.in' => 'Platform harus salah satu dari: web, android, ios',
        ];
    }
}
