<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * RegisterRequest — Validation de l'inscription
 *
 * Principe SOLID — S (Single Responsibility) :
 *   La validation est une responsabilité séparée du controller.
 */
class RegisterRequest extends FormRequest
{
    /**
     * Tout le monde peut s'inscrire.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Règles de validation.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'min:2', 'max:50', 'regex:/^[\p{L}\s\-]+$/u'],
            'last_name'  => ['required', 'string', 'min:2', 'max:50', 'regex:/^[\p{L}\s\-]+$/u'],
            'email'      => ['required', 'email:rfc,dns', 'max:191', 'unique:users,email'],
            'password'   => [
                'required',
                'string',
                'min:8',
                'max:72',
                // min 1 majuscule, 1 chiffre, 1 caractère spécial
                'regex:/^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&\-_#])[A-Za-z\d@$!%*?&\-_#]+$/',
                'confirmed', // requiert password_confirmation
            ],
        ];
    }

    /**
     * Messages d'erreur personnalisés en français.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required'  => 'Le prénom est obligatoire.',
            'first_name.min'       => 'Le prénom doit comporter au moins 2 caractères.',
            'first_name.max'       => 'Le prénom ne peut pas dépasser 50 caractères.',
            'first_name.regex'     => 'Le prénom ne peut contenir que des lettres, espaces et tirets.',

            'last_name.required'   => 'Le nom est obligatoire.',
            'last_name.min'        => 'Le nom doit comporter au moins 2 caractères.',
            'last_name.max'        => 'Le nom ne peut pas dépasser 50 caractères.',
            'last_name.regex'      => 'Le nom ne peut contenir que des lettres, espaces et tirets.',

            'email.required'       => "L'adresse email est obligatoire.",
            'email.email'          => "L'adresse email n'est pas valide.",
            'email.unique'         => 'Cette adresse email est déjà utilisée.',

            'password.required'    => 'Le mot de passe est obligatoire.',
            'password.min'         => 'Le mot de passe doit comporter au moins 8 caractères.',
            'password.max'         => 'Le mot de passe ne peut pas dépasser 72 caractères.',
            'password.regex'       => 'Le mot de passe doit contenir au moins une majuscule, un chiffre et un caractère spécial (@$!%*?&-_#).',
            'password.confirmed'   => 'La confirmation du mot de passe ne correspond pas.',
        ];
    }
}
