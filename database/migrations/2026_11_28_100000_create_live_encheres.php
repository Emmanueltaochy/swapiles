<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Enchères pendant les lives.
 *
 * Modèle « courtage en ligne » (art. L321-3 du Code de commerce) : pas
 * d'adjudication par Swap'Îles. À la fin du compte à rebours, c'est le
 * VENDEUR qui accepte (ou non) la meilleure offre ; l'acheteur paie ensuite
 * comme pour un achat normal. Montants en centimes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_encheres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            // en_cours → terminee (attend le vendeur) | sans_offre
            // terminee → acceptee (le gagnant paie) | refusee
            // acceptee → payee | impayee (2e chance éventuelle)
            $table->string('statut', 20)->default('en_cours')->index();
            $table->unsignedInteger('prix_depart');
            $table->unsignedInteger('pas');
            $table->unsignedInteger('prix_actuel');
            $table->foreignId('meneur_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('nb_offres')->default(0);
            $table->boolean('mort_subite')->default(false);
            $table->unsignedSmallInteger('duree_secondes');
            $table->timestamp('fin_at', 3)->nullable();
            // Prix de l'annonce avant l'enchère (rétabli si personne ne paie).
            $table->decimal('prix_annonce_origine', 10, 2)->nullable();
            $table->foreignId('gagnant_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('prix_gagnant')->nullable();
            $table->unsignedTinyInteger('rang_gagnant')->default(1);
            $table->timestamp('accepte_at')->nullable();
            $table->timestamp('paiement_limite_at')->nullable();
            $table->timestamps();
        });

        Schema::create('live_offres', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained('live_sessions')->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained('listings')->cascadeOnDelete();
            // Null tant que l'enchère n'a pas commencé (pré-enchère).
            $table->foreignId('live_enchere_id')->nullable()->constrained('live_encheres')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('montant');
            $table->string('type', 12)->default('offre'); // offre | pre
            $table->timestamp('created_at', 3)->nullable();
            $table->index(['live_enchere_id', 'montant']);
            $table->index(['live_session_id', 'listing_id', 'type']);
        });

        Schema::table('live_session_listing', function (Blueprint $table) {
            // « fixe » : achat immédiat ; « enchere » : vendu aux enchères pendant le live.
            $table->string('mode', 10)->default('fixe');
        });

        Schema::table('users', function (Blueprint $table) {
            // « Je m'engage à payer si je gagne » : accepté une fois.
            $table->timestamp('encheres_conditions_at')->nullable();
            // Enchères gagnées puis non payées : à 2, plus d'enchères.
            $table->unsignedTinyInteger('encheres_impayees')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['encheres_conditions_at', 'encheres_impayees']);
        });
        Schema::table('live_session_listing', function (Blueprint $table) {
            $table->dropColumn('mode');
        });
        Schema::dropIfExists('live_offres');
        Schema::dropIfExists('live_encheres');
    }
};
