<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reviews')) {
            Schema::create('reviews', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('product_id');
                $table->unsignedInteger('user_id');
                $table->unsignedTinyInteger('rating');
                $table->string('title', 191)->nullable();
                $table->text('comment')->nullable();
                $table->boolean('is_verified')->default(false);
                $table->string('status', 20)->default('pending');
                $table->unsignedInteger('helpful_count')->default(0);
                $table->unsignedInteger('reported_count')->default(0);
                $table->text('admin_notes')->nullable();
                $table->unsignedInteger('moderated_by')->nullable();
                $table->timestamp('moderated_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['product_id', 'user_id'], 'uq_one_review');
                $table->index(['product_id', 'status'], 'idx_reviews_product_status');
                $table->index(['status', 'created_at'], 'idx_reviews_status_created');
                $table->index(['reported_count'], 'idx_reviews_reported');

                $table->foreign('product_id', 'fk_review_product')
                    ->references('id')
                    ->on('products')
                    ->cascadeOnDelete();
                $table->foreign('user_id', 'fk_review_user')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
                $table->foreign('moderated_by', 'fk_review_moderated_by')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        } else {
            $hasTitle = Schema::hasColumn('reviews', 'title');
            $hasStatus = Schema::hasColumn('reviews', 'status');
            $hasHelpfulCount = Schema::hasColumn('reviews', 'helpful_count');
            $hasReportedCount = Schema::hasColumn('reviews', 'reported_count');
            $hasAdminNotes = Schema::hasColumn('reviews', 'admin_notes');
            $hasModeratedBy = Schema::hasColumn('reviews', 'moderated_by');
            $hasModeratedAt = Schema::hasColumn('reviews', 'moderated_at');
            $hasUpdatedAt = Schema::hasColumn('reviews', 'updated_at');
            $hasDeletedAt = Schema::hasColumn('reviews', 'deleted_at');

            if (
                ! $hasTitle
                || ! $hasStatus
                || ! $hasHelpfulCount
                || ! $hasReportedCount
                || ! $hasAdminNotes
                || ! $hasModeratedBy
                || ! $hasModeratedAt
                || ! $hasUpdatedAt
                || ! $hasDeletedAt
            ) {
                Schema::table('reviews', function (Blueprint $table) use (
                    $hasTitle,
                    $hasStatus,
                    $hasHelpfulCount,
                    $hasReportedCount,
                    $hasAdminNotes,
                    $hasModeratedBy,
                    $hasModeratedAt,
                    $hasUpdatedAt,
                    $hasDeletedAt
                ): void {
                    if (! $hasTitle) {
                        $table->string('title', 191)->nullable()->after('rating');
                    }

                    if (! $hasStatus) {
                        $table->string('status', 20)->default('pending')->after('is_verified');
                    }

                    if (! $hasHelpfulCount) {
                        $table->unsignedInteger('helpful_count')->default(0)->after('status');
                    }

                    if (! $hasReportedCount) {
                        $table->unsignedInteger('reported_count')->default(0)->after('helpful_count');
                    }

                    if (! $hasAdminNotes) {
                        $table->text('admin_notes')->nullable()->after('reported_count');
                    }

                    if (! $hasModeratedBy) {
                        $table->unsignedInteger('moderated_by')->nullable()->after('admin_notes');
                    }

                    if (! $hasModeratedAt) {
                        $table->timestamp('moderated_at')->nullable()->after('moderated_by');
                    }

                    if (! $hasUpdatedAt) {
                        $table->timestamp('updated_at')->nullable()->after('created_at');
                    }

                    if (! $hasDeletedAt) {
                        $table->softDeletes();
                    }
                });
            }
        }

        if (! Schema::hasTable('review_interactions')) {
            Schema::create('review_interactions', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('review_id');
                $table->unsignedInteger('user_id');
                $table->string('type', 20);
                $table->timestamps();

                $table->unique(['review_id', 'user_id', 'type'], 'uq_review_user_type');
                $table->index(['review_id', 'type'], 'idx_review_interactions_review_type');

                $table->foreign('review_id', 'fk_review_interaction_review')
                    ->references('id')
                    ->on('reviews')
                    ->cascadeOnDelete();
                $table->foreign('user_id', 'fk_review_interaction_user')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
            });
        }

        // Vue résumé notes produits
        DB::statement('
            CREATE OR REPLACE VIEW product_rating_summary AS
            SELECT product_id,
                   ROUND(AVG(rating), 1) AS avg_rating,
                   COUNT(*)              AS review_count
            FROM reviews
            GROUP BY product_id
        ');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS product_rating_summary');
        Schema::dropIfExists('review_interactions');
    }
};
