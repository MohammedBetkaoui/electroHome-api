<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajouter le prix de livraison au bureau de l'agence sur les wilayas
        Schema::table('wilayas', function (Blueprint $table) {
            if (! Schema::hasColumn('wilayas', 'delivery_price_agency')) {
                $table->decimal('delivery_price_agency', 10, 2)->default(0)
                    ->after('delivery_price')
                    ->comment('Prix livraison au bureau de l\'agence de livraison');
            }
        });

        // Table des tarifs de livraison par poids
        if (! Schema::hasTable('weight_pricings')) {
            Schema::create('weight_pricings', function (Blueprint $table) {
                $table->id();
                $table->decimal('max_weight_kg', 8, 2)->comment('Poids maximum (kg) pour ce tarif');
                $table->decimal('price', 10, 2)->default(0)->comment('Frais supplémentaires pour ce palier de poids');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('weight_pricings');

        Schema::table('wilayas', function (Blueprint $table) {
            $table->dropColumn('delivery_price_agency');
        });
    }
};
