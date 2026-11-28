<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remise des articles gagnés en live, choisie par le vendeur :
 *  - rendez-vous (lieu + horaire) ;
 *  - point relais (liste visible par l'acheteur avant d'enchérir) ;
 *  - livraison par le vendeur, gratuite ou payante.
 * Chaque acheteur choisit son mode une fois par live, avant sa 1re offre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_sessions', function (Blueprint $table) {
            $table->string('remise_rdv_lieu', 160)->nullable();
            $table->string('remise_rdv_quand', 120)->nullable();
            $table->boolean('remise_relais')->default(false);
            $table->boolean('remise_livraison')->default(false);
            $table->decimal('remise_livraison_prix', 8, 2)->default(0);
            $table->string('remise_livraison_zone', 120)->nullable();
        });

        Schema::create('live_remises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id');
            $table->foreignId('user_id');
            $table->string('mode', 20);
            $table->foreignId('relay_point_id')->nullable();
            $table->string('nom', 120)->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('adresse', 255)->nullable();
            $table->string('code_postal', 20)->nullable();
            $table->string('ville', 120)->nullable();
            $table->timestamps();
            $table->unique(['live_session_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_remises');
        Schema::table('live_sessions', function (Blueprint $table) {
            $table->dropColumn(['remise_rdv_lieu', 'remise_rdv_quand', 'remise_relais', 'remise_livraison', 'remise_livraison_prix', 'remise_livraison_zone']);
        });
    }
};
