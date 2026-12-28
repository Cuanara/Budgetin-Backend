<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'reset_token' => ['required_without:otp', 'nullable', 'string'],
            'otp' => ['required_without:reset_token', 'nullable', 'digits:6'],
            'password' => [
                'required',
                'string',
                'min:8',
                'regex:/[a-z]/',
                'regex:/[A-Z]/',
                'regex:/[0-9\W_]/',
                'confirmed',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 255 karakter.',
            'reset_token.required_without' => 'Token reset password atau kode OTP wajib diisi.',
            'reset_token.string' => 'Format token reset password tidak valid.',
            'otp.required_without' => 'Kode OTP atau token reset password wajib diisi.',
            'otp.digits' => 'Kode OTP harus terdiri dari 6 digit angka.',
            'password.required' => 'Password baru wajib diisi.',
            'password.string' => 'Password baru harus berupa teks.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.regex' => 'Password baru harus mengandung huruf besar, huruf kecil, serta angka atau simbol.',
            'password.confirmed' => 'Konfirmasi password baru tidak sesuai.',
        ];
    }
}
