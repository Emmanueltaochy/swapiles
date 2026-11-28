<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enchères : carte enregistrée chez Stripe avant la première offre, puis
 * débit automatique du gagnant quand le vendeur accepte.
 * On ne garde que l'identifiant Stripe de la carte et son libellé (« Visa ••4242 »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('encheres_carte_pm')->nullable();
            $table->string('encheres_carte_libelle', 60)->nullable();
        });
        Schema::table('live_encheres', function (Blueprint $table) {
            $table->foreignId('transaction_id')->nullable();
            $table->string('debit_echec', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['encheres_carte_pm', 'encheres_carte_libelle']);
        });
        Schema::table('live_encheres', function (Blueprint $table) {
            $table->dropColumn(['transaction_id', 'debit_echec']);
        });
    }
};
