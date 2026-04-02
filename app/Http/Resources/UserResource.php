<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * UserResource — Format JSON de la réponse utilisateur
 *
 * Principe SOLID — S (Single Responsibility) :
 *   La sérialisation est séparée du modèle et du controller.
 *
 * Aucune donnée sensible (password_hash) n'est jamais exposée.
 */
class UserResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'first_name' => $this->first_name,
            'last_name'  => $this->last_name,
            'full_name'  => $this->full_name,
            'email'      => $this->email,
            'role'       => $this->when(
                $this->role,
                fn () => [
                    'id'   => $this->role->id,
                    'name' => $this->role->name,
                ]
            ),
            'is_admin'      => $this->isAdmin(),
            'is_verified'   => (bool) $this->is_verified,
            'client_status' => $this->client_status ?: 'active',
            'admin_notes'   => $this->admin_notes,
            'created_at'    => $this->created_at?->toIso8601String(),
        ];
    }
}
