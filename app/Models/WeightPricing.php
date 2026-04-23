<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeightPricing extends Model
{
    protected $fillable = [
        'max_weight_kg',
        'price',
    ];

    protected function casts(): array
    {
        return [
            'max_weight_kg' => 'float',
            'price' => 'float',
        ];
    }

    /**
     * Trouve le palier correspondant à un poids total donné.
     * Retourne null si aucun palier n'est configuré.
     */
    public static function forWeight(float $weightKg): ?self
    {
        if ($weightKg <= 0) {
            return null;
        }

        // Trouver le palier le plus bas dont max_weight_kg >= weightKg
        $tier = self::where('max_weight_kg', '>=', $weightKg)
            ->orderBy('max_weight_kg')
            ->first();

        // Si le poids dépasse tous les paliers, utiliser le plus élevé
        if (! $tier) {
            $tier = self::orderBy('max_weight_kg', 'desc')->first();
        }

        return $tier;
    }
}
