<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vitrine des vendeurs pros : horaires de la boutique, position sur la carte
 * (adresse géolocalisée), téléphone affiché (au choix du pro) et WhatsApp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'pro_horaires')) {
                $table->json('pro_horaires')->nullable();
                $table->decimal('pro_latitude', 10, 7)->nullable();
                $table->decimal('pro_longitude', 10, 7)->nullable();
                $table->boolean('pro_telephone_public')->default(false);
                $table->boolean('pro_whatsapp')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['pro_horaires', 'pro_latitude', 'pro_longitude', 'pro_telephone_public', 'pro_whatsapp']);
        });
    }
};
