<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration initiale — crée toutes les tables du schéma de base.
 * Les migrations suivantes (add_*, create_*) utilisent des gardes hasColumn/hasTable
 * pour rester idempotentes lors d'un migrate:fresh.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── 1. Rôles ─────────────────────────────────────────────────────────
        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->autoIncrement();
                $table->string('name', 50);
                $table->string('description', 255)->nullable();
            });

            DB::table('roles')->insert([
                ['id' => 1, 'name' => 'admin',  'description' => "Accès complet à l'administration"],
                ['id' => 2, 'name' => 'user',   'description' => 'Utilisateur standard'],
            ]);
        }

        // ── 2. Utilisateurs ──────────────────────────────────────────────────
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->increments('id');
                $table->string('first_name', 50);
                $table->string('last_name', 50);
                $table->string('email', 191)->unique('uq_user_email');
                $table->string('password_hash', 255)->nullable();
                $table->boolean('is_verified')->default(false);
                $table->enum('client_status', ['active', 'inactive', 'blocked'])->default('active');
                $table->text('admin_notes')->nullable();
                $table->unsignedTinyInteger('role_id')->default(2);
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->foreign('role_id', 'fk_user_role')->references('id')->on('roles');
            });
        }

        // ── 3. Marques ───────────────────────────────────────────────────────
        if (! Schema::hasTable('brands')) {
            Schema::create('brands', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 100);
                $table->string('slug', 100)->unique('uq_brand_slug');
                $table->string('logo_url', 500)->nullable();
            });
        }

        // ── 4. Catégories ────────────────────────────────────────────────────
        if (! Schema::hasTable('categories')) {
            Schema::create('categories', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 100);
                $table->string('slug', 100)->unique('uq_category_slug');
                $table->dateTime('created_at')->useCurrent();
                $table->text('description')->nullable();
                $table->unsignedInteger('parent_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_enabled')->default(true);
                $table->unsignedTinyInteger('sort_order')->default(0);
                $table->string('icon', 10)->nullable();

                $table->foreign('parent_id', 'fk_category_parent')
                    ->references('id')->on('categories')->nullOnDelete();
            });
        }

        // ── 5. Méthodes de livraison ─────────────────────────────────────────
        if (! Schema::hasTable('delivery_methods')) {
            Schema::create('delivery_methods', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->autoIncrement();
                $table->string('name', 50);
                $table->string('label', 100);
                $table->string('description', 255)->nullable();
                $table->decimal('price', 10, 2)->default(0);
                $table->unsignedTinyInteger('delay_min')->nullable();
                $table->unsignedTinyInteger('delay_max')->nullable();
                $table->boolean('is_active')->default(true);
            });

            DB::table('delivery_methods')->insert([
                'id'          => 1,
                'name'        => 'standard',
                'label'       => 'Livraison standard',
                'description' => 'Livraison à domicile ou en agence',
                'price'       => 0.00,
                'delay_min'   => 3,
                'delay_max'   => 7,
                'is_active'   => 1,
            ]);
        }

        // ── 6. Règles de livraison (fallback) ────────────────────────────────
        if (! Schema::hasTable('delivery_rules')) {
            Schema::create('delivery_rules', function (Blueprint $table) {
                $table->increments('id');
                $table->decimal('free_threshold', 10, 2)->default(70000);
                $table->decimal('standard_fee', 10, 2)->default(4000);
                $table->timestamps();
            });

            DB::table('delivery_rules')->insert([
                'free_threshold' => 70000.00,
                'standard_fee'   => 4000.00,
            ]);
        }

        // ── 7. Codes promo ───────────────────────────────────────────────────
        if (! Schema::hasTable('promo_codes')) {
            Schema::create('promo_codes', function (Blueprint $table) {
                $table->increments('id');
                $table->string('code', 50)->unique('uq_promo_code');
                $table->enum('discount_type', ['percent', 'fixed'])->default('percent');
                $table->decimal('discount_value', 10, 2);
                $table->decimal('min_order', 10, 2)->nullable();
                $table->unsignedInteger('max_uses')->nullable();
                $table->unsignedInteger('used_count')->default(0);
                $table->dateTime('expires_at')->nullable();
                $table->boolean('is_active')->default(true);
                $table->dateTime('created_at')->useCurrent();
            });
        }

        // ── 8. Promotions ────────────────────────────────────────────────────
        if (! Schema::hasTable('promotions')) {
            Schema::create('promotions', function (Blueprint $table) {
                $table->increments('id');
                $table->string('title', 255);
                $table->enum('type', ['flash', 'daily', 'seasonal', 'category'])->default('flash');
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                $table->boolean('is_active')->default(true);
                $table->dateTime('created_at')->useCurrent();
            });
        }

        // ── 9. Produits (avec soft-deletes + weight_kg) ──────────────────────
        if (! Schema::hasTable('products')) {
            Schema::create('products', function (Blueprint $table) {
                $table->increments('id');
                $table->string('slug', 191)->unique('uq_product_slug');
                $table->string('name', 255);
                $table->string('sku', 50)->nullable();
                $table->unsignedInteger('brand_id');
                $table->unsignedInteger('category_id');
                $table->decimal('price', 10, 2);
                $table->decimal('old_price', 10, 2)->nullable();
                $table->string('energy_class', 10)->nullable();
                $table->text('specs')->nullable();
                $table->text('description')->nullable();
                $table->enum('status', ['active', 'draft', 'outofstock'])->default('active');
                $table->string('color', 100)->nullable();
                $table->unsignedTinyInteger('warranty_years')->default(2);
                $table->unsignedInteger('stock')->default(0);
                $table->decimal('weight_kg', 8, 2)->nullable();
                $table->boolean('is_active')->default(true);
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();
                $table->softDeletes(); // deleted_at

                $table->foreign('brand_id', 'fk_product_brand')
                    ->references('id')->on('brands');
                $table->foreign('category_id', 'fk_product_category')
                    ->references('id')->on('categories');
            });
        }

        // ── 10. Images produits ──────────────────────────────────────────────
        if (! Schema::hasTable('product_images')) {
            Schema::create('product_images', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('product_id');
                $table->string('url', 500);
                $table->unsignedTinyInteger('position')->default(0);
                $table->boolean('is_main')->default(false);

                $table->foreign('product_id', 'fk_img_product')
                    ->references('id')->on('products')->cascadeOnDelete();
            });
        }

        // ── 11. Spécifications produits ──────────────────────────────────────
        if (! Schema::hasTable('product_specs')) {
            Schema::create('product_specs', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('product_id');
                $table->string('spec_key', 100);
                $table->string('spec_value', 255);
                $table->unsignedTinyInteger('position')->default(0);

                $table->foreign('product_id', 'fk_spec_product')
                    ->references('id')->on('products')->cascadeOnDelete();
            });
        }

        // ── 12. Produits en promotion (avec trigger discount_pct) ────────────
        if (! Schema::hasTable('product_promotions')) {
            Schema::create('product_promotions', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('product_id');
                $table->unsignedInteger('promotion_id');
                $table->decimal('old_price', 10, 2);
                $table->decimal('promo_price', 10, 2);
                $table->unsignedTinyInteger('discount_pct');
                $table->boolean('is_spotlight')->default(false);
                $table->dateTime('created_at')->useCurrent();

                $table->foreign('product_id', 'fk_pp_product')
                    ->references('id')->on('products')->cascadeOnDelete();
                $table->foreign('promotion_id', 'fk_pp_promotion')
                    ->references('id')->on('promotions')->cascadeOnDelete();
            });

            DB::statement('
                CREATE TRIGGER trg_discount_pct BEFORE INSERT ON product_promotions FOR EACH ROW
                BEGIN
                    SET NEW.discount_pct = ROUND((1 - NEW.promo_price / NEW.old_price) * 100);
                END
            ');
        }

        // ── 13. Adresses de livraison ────────────────────────────────────────
        if (! Schema::hasTable('shipping_addresses')) {
            Schema::create('shipping_addresses', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->nullable();
                $table->string('first_name', 50);
                $table->string('last_name', 50);
                $table->string('address', 255);
                $table->string('postal_code', 10)->nullable();
                $table->string('city', 100);
                // wilaya_id est tinyint pour correspondre au dump SQL
                // (2026_04_22 migration gère la FK séparément)
                $table->unsignedTinyInteger('wilaya_id')->nullable();
                $table->string('phone', 20);
                $table->boolean('is_default')->default(false);
                $table->dateTime('created_at')->useCurrent();

                $table->foreign('user_id', 'fk_address_user')
                    ->references('id')->on('users')->nullOnDelete();
            });
        }

        // ── 14. Paniers ──────────────────────────────────────────────────────
        if (! Schema::hasTable('carts')) {
            Schema::create('carts', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->nullable();
                $table->string('session_id', 128)->nullable();
                $table->unsignedInteger('promo_code_id')->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->foreign('user_id', 'fk_cart_user')
                    ->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('promo_code_id', 'fk_cart_promo')
                    ->references('id')->on('promo_codes')->nullOnDelete();
            });
        }

        // ── 15. Articles du panier ───────────────────────────────────────────
        if (! Schema::hasTable('cart_items')) {
            Schema::create('cart_items', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('cart_id');
                $table->unsignedInteger('product_id');
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_price', 10, 2);
                $table->dateTime('added_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->unique(['cart_id', 'product_id'], 'uq_cart_product');
                $table->foreign('cart_id', 'fk_item_cart')
                    ->references('id')->on('carts')->cascadeOnDelete();
                $table->foreign('product_id', 'fk_item_product')
                    ->references('id')->on('products')->cascadeOnDelete();
            });
        }

        // ── 16. Commandes (avec trigger numéro) ──────────────────────────────
        if (! Schema::hasTable('orders')) {
            Schema::create('orders', function (Blueprint $table) {
                $table->increments('id');
                $table->string('order_number', 20)->unique('uq_order_number');
                $table->string('tracking_number', 255)->nullable();
                $table->unsignedInteger('user_id')->nullable();
                $table->unsignedInteger('shipping_address_id');
                $table->unsignedTinyInteger('delivery_method_id')->nullable();
                $table->decimal('subtotal', 10, 2);
                $table->decimal('delivery_cost', 10, 2)->default(0);
                $table->decimal('discount_amount', 10, 2)->default(0);
                $table->decimal('total_ttc', 10, 2);
                $table->unsignedInteger('promo_code_id')->nullable();
                $table->enum('payment_method', ['cash_on_delivery'])->default('cash_on_delivery');
                $table->enum('payment_status', ['pending', 'paid', 'failed'])->default('pending');
                $table->dateTime('paid_at')->nullable();
                $table->enum('status', ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'returned'])->default('pending');
                $table->date('estimated_delivery')->nullable();
                $table->text('notes')->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->foreign('user_id', 'fk_order_user')
                    ->references('id')->on('users')->nullOnDelete();
                $table->foreign('shipping_address_id', 'fk_order_address')
                    ->references('id')->on('shipping_addresses');
                $table->foreign('delivery_method_id', 'fk_order_delivery')
                    ->references('id')->on('delivery_methods')->nullOnDelete();
                $table->foreign('promo_code_id', 'fk_order_promo')
                    ->references('id')->on('promo_codes')->nullOnDelete();
            });

            DB::statement("
                CREATE TRIGGER trg_order_number BEFORE INSERT ON orders FOR EACH ROW
                BEGIN
                    SET NEW.order_number = CONCAT(
                        'EH-',
                        YEAR(NOW()),
                        '-',
                        LPAD((SELECT COUNT(*) + 1 FROM orders), 4, '0')
                    );
                END
            ");
        }

        // ── 17. Articles de commande ─────────────────────────────────────────
        if (! Schema::hasTable('order_items')) {
            Schema::create('order_items', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('order_id');
                $table->unsignedInteger('product_id');
                $table->string('product_name', 255);
                $table->string('product_brand', 100);
                $table->decimal('unit_price', 10, 2);
                $table->unsignedInteger('quantity');
                $table->decimal('subtotal', 10, 2);

                $table->foreign('order_id', 'fk_oi_order')
                    ->references('id')->on('orders')->cascadeOnDelete();
                $table->foreign('product_id', 'fk_oi_product')
                    ->references('id')->on('products');
            });
        }

        // ── 18. Historique statut commande ───────────────────────────────────
        if (! Schema::hasTable('order_status_history')) {
            Schema::create('order_status_history', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('order_id');
                $table->enum('status', ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'returned']);
                $table->string('note', 255)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->foreign('order_id', 'fk_history_order')
                    ->references('id')->on('orders')->cascadeOnDelete();
            });
        }

        // ── 19. Tokens de réinitialisation mot de passe ──────────────────────
        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->string('token', 255);
                $table->dateTime('expires_at');
                $table->dateTime('used_at')->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->foreign('user_id', 'fk_reset_user')
                    ->references('id')->on('users')->cascadeOnDelete();
            });
        }

        // ── 20. Fournisseurs OAuth ───────────────────────────────────────────
        if (! Schema::hasTable('oauth_providers')) {
            Schema::create('oauth_providers', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->enum('provider', ['google', 'apple']);
                $table->string('provider_id', 255);
                $table->dateTime('created_at')->useCurrent();

                $table->unique(['provider', 'provider_id'], 'uq_oauth');
                $table->foreign('user_id', 'fk_oauth_user')
                    ->references('id')->on('users')->cascadeOnDelete();
            });
        }

        // ── 21. Questions & réponses ─────────────────────────────────────────
        if (! Schema::hasTable('questions_answers')) {
            Schema::create('questions_answers', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('product_id');
                $table->unsignedInteger('user_id');
                $table->text('question');
                $table->text('answer')->nullable();
                $table->unsignedInteger('answered_by')->nullable();
                $table->dateTime('answered_at')->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->foreign('product_id', 'fk_qa_product')
                    ->references('id')->on('products')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_qa_user')
                    ->references('id')->on('users')->cascadeOnDelete();
            });
        }

        // ── 22. Motifs de retour ─────────────────────────────────────────────
        if (! Schema::hasTable('return_reasons')) {
            Schema::create('return_reasons', function (Blueprint $table) {
                $table->increments('id');
                $table->string('code', 50)->unique('uq_return_reason_code');
                $table->string('label', 100);
            });

            DB::table('return_reasons')->insert([
                ['code' => 'defective',       'label' => 'Produit défectueux'],
                ['code' => 'wrong_item',      'label' => 'Mauvais produit reçu'],
                ['code' => 'damaged',         'label' => 'Produit endommagé'],
                ['code' => 'not_as_described','label' => 'Non conforme à la description'],
                ['code' => 'changed_mind',    'label' => "Changement d'avis"],
                ['code' => 'late_delivery',   'label' => 'Livraison trop tardive'],
                ['code' => 'refused_delivery','label' => 'Refuse a la livraison'],
                ['code' => 'customer_absent', 'label' => 'Client absent'],
            ]);
        }

        // ── 23. Retours (avec trigger numéro) ────────────────────────────────
        if (! Schema::hasTable('returns')) {
            Schema::create('returns', function (Blueprint $table) {
                $table->increments('id');
                $table->string('return_number', 20);
                $table->unsignedInteger('order_id');
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('reason_id');
                $table->text('reason_detail')->nullable();
                $table->decimal('refund_amount', 10, 2)->default(0);
                $table->string('refund_method', 100)->nullable();
                $table->enum('status', ['pending', 'approved', 'pickup', 'received', 'inspecting', 'refunded', 'rejected'])->default('pending');
                $table->text('admin_notes')->nullable();
                $table->unsignedTinyInteger('photos_count')->default(0);
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->foreign('order_id', 'fk_return_order')
                    ->references('id')->on('orders')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_return_user')
                    ->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('reason_id', 'fk_return_reason')
                    ->references('id')->on('return_reasons');
            });

            DB::statement("
                CREATE TRIGGER trg_return_number BEFORE INSERT ON returns FOR EACH ROW
                BEGIN
                    SET NEW.return_number = CONCAT(
                        'RET-',
                        LPAD((SELECT COUNT(*) + 1 FROM returns), 4, '0')
                    );
                END
            ");
        }

        // ── 24. Articles retournés ───────────────────────────────────────────
        if (! Schema::hasTable('return_items')) {
            Schema::create('return_items', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('return_id');
                $table->unsignedInteger('product_id');
                $table->string('product_name', 255);
                $table->string('sku', 50);
                $table->decimal('unit_price', 10, 2);
                $table->unsignedInteger('quantity')->default(1);

                $table->foreign('return_id', 'fk_ri_return')
                    ->references('id')->on('returns')->cascadeOnDelete();
                $table->foreign('product_id', 'fk_ri_product')
                    ->references('id')->on('products');
            });
        }

        // ── 25. Photos de retour (avec trigger compteur) ─────────────────────
        if (! Schema::hasTable('return_photos')) {
            Schema::create('return_photos', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('return_id');
                $table->string('file_path', 500);
                $table->dateTime('uploaded_at')->useCurrent();

                $table->foreign('return_id', 'fk_rp_return')
                    ->references('id')->on('returns')->cascadeOnDelete();
            });

            DB::statement('
                CREATE TRIGGER trg_photos_count AFTER INSERT ON return_photos FOR EACH ROW
                BEGIN
                    UPDATE returns
                    SET photos_count = (
                        SELECT COUNT(*) FROM return_photos WHERE return_id = NEW.return_id
                    )
                    WHERE id = NEW.return_id;
                END
            ');
        }

        // ── 26. Historique statut retour ─────────────────────────────────────
        if (! Schema::hasTable('return_status_history')) {
            Schema::create('return_status_history', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('return_id');
                $table->enum('status', ['pending', 'approved', 'pickup', 'received', 'inspecting', 'refunded', 'rejected']);
                $table->string('note', 255)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->dateTime('created_at')->useCurrent();

                $table->foreign('return_id', 'fk_rsh_return')
                    ->references('id')->on('returns')->cascadeOnDelete();
            });
        }

        // ── 27. Favoris ──────────────────────────────────────────────────────
        if (! Schema::hasTable('favorites')) {
            Schema::create('favorites', function (Blueprint $table) {
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('product_id');
                $table->dateTime('created_at')->useCurrent();

                $table->primary(['user_id', 'product_id']);
                $table->foreign('user_id', 'fk_fav_user')
                    ->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('product_id', 'fk_fav_product')
                    ->references('id')->on('products')->cascadeOnDelete();
            });
        }

        // ── 28. Vue résumé panier ─────────────────────────────────────────────
        DB::statement('
            CREATE OR REPLACE VIEW v_cart_summary AS
            SELECT
                c.id   AS cart_id,
                c.user_id,
                SUM(ci.quantity * ci.unit_price)  AS subtotal,
                dr.free_threshold,
                dr.standard_fee,
                CASE
                    WHEN SUM(ci.quantity * ci.unit_price) >= dr.free_threshold THEN 0
                    ELSE dr.standard_fee
                END AS delivery_fee,
                SUM(ci.quantity * ci.unit_price) + CASE
                    WHEN SUM(ci.quantity * ci.unit_price) >= dr.free_threshold THEN 0
                    ELSE dr.standard_fee
                END AS total_ttc
            FROM carts c
            JOIN cart_items   ci ON ci.cart_id = c.id
            JOIN delivery_rules dr ON dr.id = 1
            GROUP BY c.id, c.user_id, dr.free_threshold, dr.standard_fee
        ');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_cart_summary');

        // Triggers
        DB::statement('DROP TRIGGER IF EXISTS trg_photos_count');
        DB::statement('DROP TRIGGER IF EXISTS trg_return_number');
        DB::statement('DROP TRIGGER IF EXISTS trg_discount_pct');
        DB::statement('DROP TRIGGER IF EXISTS trg_order_number');

        // Tables dans l'ordre inverse des dépendances
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('return_status_history');
        Schema::dropIfExists('return_photos');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('returns');
        Schema::dropIfExists('return_reasons');
        Schema::dropIfExists('questions_answers');
        Schema::dropIfExists('oauth_providers');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
        Schema::dropIfExists('shipping_addresses');
        Schema::dropIfExists('product_promotions');
        Schema::dropIfExists('product_specs');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('promotions');
        Schema::dropIfExists('promo_codes');
        Schema::dropIfExists('delivery_rules');
        Schema::dropIfExists('delivery_methods');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('users');
        Schema::dropIfExists('roles');
    }
};
