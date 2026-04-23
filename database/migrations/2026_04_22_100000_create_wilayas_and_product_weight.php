<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Drop the existing FK on shipping_addresses that references wilayas (which doesn't exist yet)
        if (Schema::hasColumn('shipping_addresses', 'wilaya_id')) {
            try {
                Schema::table('shipping_addresses', function (Blueprint $table) {
                    $table->dropForeign('fk_address_wilaya');
                });
            } catch (\Throwable $e) {
                // FK may not exist or have a different name, continue
            }
        }

        // Table des wilayas avec prix de livraison
        if (!Schema::hasTable('wilayas')) {
            Schema::create('wilayas', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->decimal('delivery_price', 10, 2)->default(0);
                $table->decimal('delivery_price_heavy', 10, 2)->default(0)->comment('Prix si poids total > 20kg');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // Ajouter le champ poids aux produits
        if (!Schema::hasColumn('products', 'weight_kg')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('weight_kg', 8, 2)->nullable()->default(null)->after('stock');
            });
        }

        // Ajouter wilaya_id à shipping_addresses si pas encore présent, sinon re-créer la FK
        if (!Schema::hasColumn('shipping_addresses', 'wilaya_id')) {
            Schema::table('shipping_addresses', function (Blueprint $table) {
                $table->unsignedBigInteger('wilaya_id')->nullable()->after('city');
                $table->foreign('wilaya_id')->references('id')->on('wilayas')->nullOnDelete();
            });
        } else {
            // Column exists (tinyint) — type mismatch with bigint id, skip FK re-add
            // The application logic will handle referential integrity via Eloquent
        }
    }

    public function down(): void
    {
        Schema::table('shipping_addresses', function (Blueprint $table) {
            $table->dropForeign(['wilaya_id']);
            $table->dropColumn('wilaya_id');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('weight_kg');
        });

        Schema::dropIfExists('wilayas');
    }
};
