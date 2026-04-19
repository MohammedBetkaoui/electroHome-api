<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_settings', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('shop_name', 191)->default('ElectroHome');
            $table->string('support_email', 191)->default('support@electrohome.dz');
            $table->string('phone', 50)->default('+213 35 68 12 34');
            $table->string('whatsapp', 255)->default('+213 555 00 00 00');
            $table->text('address')->nullable();
            $table->string('facebook', 2048)->default('https://facebook.com/electrohome.dz');
            $table->string('instagram', 2048)->default('https://instagram.com/electrohome.dz');
            $table->string('tiktok', 2048)->default('https://tiktok.com/@electrohome.dz');
            $table->string('youtube', 2048)->default('https://youtube.com/@electrohome-dz');
            $table->string('working_days', 191)->default('Lundi - Samedi');
            $table->string('opening_time', 10)->default('09:00');
            $table->string('closing_time', 10)->default('19:00');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
    }
};