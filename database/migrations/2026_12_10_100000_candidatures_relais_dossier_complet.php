<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Candidature point relais COMPLÈTE : tout ce qu'il faut pour vérifier le
 * commerce automatiquement (SIRET, adresse, horaires, photos) et le valider
 * en un clic. Colonnes ajoutées seulement : aucune donnée existante touchée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidatures_relais', function (Blueprint $t) {
            $t->string('type_commerce', 60)->nullable()->after('commerce');
            $t->string('siret', 14)->nullable()->index()->after('type_commerce');
            $t->string('raison_sociale', 191)->nullable()->after('siret');
            $t->string('adresse', 191)->nullable()->after('ville');
            $t->string('code_postal', 10)->nullable()->after('adresse');
            $t->decimal('latitude', 10, 7)->nullable()->after('code_postal');
            $t->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $t->json('horaires_semaine')->nullable()->after('horaires');
            $t->string('photo_devanture', 255)->nullable();
            $t->string('photo_stockage', 255)->nullable();
            $t->unsignedSmallInteger('capacite_colis')->nullable();
            $t->timestamp('charte_lue_at')->nullable();
            $t->json('verifications')->nullable();
            $t->string('verdict', 20)->nullable()->index();
            $t->timestamp('verifie_at')->nullable();
            $t->boolean('compte_cree')->default(false);
            $t->timestamp('decision_at')->nullable();
            $t->text('motif_refus')->nullable();
            $t->timestamp('relance_charte_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('candidatures_relais', function (Blueprint $t) {
            $t->dropColumn([
                'type_commerce', 'siret', 'raison_sociale', 'adresse', 'code_postal', 'latitude', 'longitude',
                'horaires_semaine', 'photo_devanture', 'photo_stockage', 'capacite_colis', 'charte_lue_at',
                'verifications', 'verdict', 'verifie_at', 'compte_cree', 'decision_at', 'motif_refus', 'relance_charte_at',
            ]);
        });
    }
};
