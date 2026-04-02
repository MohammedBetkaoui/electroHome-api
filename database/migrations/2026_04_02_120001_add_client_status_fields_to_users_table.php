<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $hasClientStatus = Schema::hasColumn('users', 'client_status');
        $hasAdminNotes = Schema::hasColumn('users', 'admin_notes');

        if ($hasClientStatus && $hasAdminNotes) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($hasClientStatus, $hasAdminNotes): void {
            if (! $hasClientStatus) {
                $table->enum('client_status', ['active', 'inactive', 'blocked'])
                    ->default('active')
                    ->after('is_verified');
            }

            if (! $hasAdminNotes) {
                $table->text('admin_notes')->nullable()->after('client_status');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $hasClientStatus = Schema::hasColumn('users', 'client_status');
        $hasAdminNotes = Schema::hasColumn('users', 'admin_notes');

        if (! $hasClientStatus && ! $hasAdminNotes) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($hasClientStatus, $hasAdminNotes): void {
            if ($hasAdminNotes) {
                $table->dropColumn('admin_notes');
            }

            if ($hasClientStatus) {
                $table->dropColumn('client_status');
            }
        });
    }
};
