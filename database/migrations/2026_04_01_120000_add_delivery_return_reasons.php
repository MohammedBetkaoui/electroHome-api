<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('return_reasons')) {
            return;
        }

        DB::table('return_reasons')->updateOrInsert(
            ['code' => 'refused_delivery'],
            ['label' => 'Refuse a la livraison']
        );

        DB::table('return_reasons')->updateOrInsert(
            ['code' => 'customer_absent'],
            ['label' => 'Client absent']
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable('return_reasons')) {
            return;
        }

        DB::table('return_reasons')->whereIn('code', ['refused_delivery', 'customer_absent'])->delete();
    }
};
