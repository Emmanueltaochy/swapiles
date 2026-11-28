<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panier du live : les achats et enchères gagnées d'un acheteur pendant un
 * live sont débités en UNE fois à la fin du live (un seul frais fixe Stripe).
 * panier_live : null (vente classique) | en_attente | paye | echec.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('panier_live', 12)->nullable()->after('live_session_id');
            $table->index(['panier_live', 'live_session_id', 'buyer_id']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['panier_live', 'live_session_id', 'buyer_id']);
            $table->dropColumn('panier_live');
        });
    }
};
