<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpsertStoreSettingRequest extends FormRequest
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
            'shopName' => ['nullable', 'string', 'max:191'],
            'supportEmail' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:50'],
            'whatsapp' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'facebook' => ['nullable', 'string', 'max:2048'],
            'instagram' => ['nullable', 'string', 'max:2048'],
            'tiktok' => ['nullable', 'string', 'max:2048'],
            'youtube' => ['nullable', 'string', 'max:2048'],
            'workingDays' => ['nullable', 'string', 'max:191'],
            'openingTime' => ['nullable', 'date_format:H:i'],
            'closingTime' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'supportEmail.email' => "L'email support doit etre une adresse valide.",
            'openingTime.date_format' => "L'heure d'ouverture doit respecter le format HH:MM.",
            'closingTime.date_format' => "L'heure de fermeture doit respecter le format HH:MM.",
        ];
    }
}