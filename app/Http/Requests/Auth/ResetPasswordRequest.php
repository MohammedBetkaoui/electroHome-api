<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * ResetPasswordRequest — Réinitialisation du mot de passe
 */
class ResetPasswordRequest extends FormRequest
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
            'token'    => ['required', 'string'],
            'email'    => ['required', 'email', 'max:191'],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:72',
                'regex:/^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&\-_#])[A-Za-z\d@$!%*?&\-_#]+$/',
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
            'token.required'    => 'Le token est obligatoire.',
            'email.required'    => "L'adresse email est obligatoire.",
            'password.required' => 'Le nouveau mot de passe est obligatoire.',
            'password.min'      => 'Le mot de passe doit comporter au moins 8 caractères.',
            'password.regex'    => 'Le mot de passe doit contenir au moins une majuscule, un chiffre et un caractère spécial.',
            'password.confirmed'=> 'La confirmation du mot de passe ne correspond pas.',
        ];
    }
}
