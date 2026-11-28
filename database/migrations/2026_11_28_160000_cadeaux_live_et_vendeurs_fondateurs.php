<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Cadeaux gratuits pendant les lives : le vendeur offre un article, les
 *   spectateurs participent d'un geste (gratuit, sans obligation d'achat),
 *   un gagnant est tiré au hasard devant tout le monde.
 * - Vendeurs fondateurs : badge, et pour les pros 0 % de commission 3 mois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_cadeaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->index();
            $table->foreignId('listing_id')->nullable();
            $table->string('titre', 120);
            $table->string('statut', 20)->default('ouvert'); // ouvert, tire, sans_participant
            $table->dateTime('fin_at', 3);
            $table->unsignedInteger('nb_participants')->default(0);
            $table->foreignId('gagnant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('live_cadeau_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_cadeau_id');
            $table->foreignId('user_id');
            $table->timestamp('created_at')->nullable();
            $table->unique(['live_cadeau_id', 'user_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('vendeur_fondateur_at')->nullable();
            $table->date('pro_commission_offerte_jusqua')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_cadeau_participants');
        Schema::dropIfExists('live_cadeaux');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['vendeur_fondateur_at', 'pro_commission_offerte_jusqua']);
        });
    }
};
