<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Origine d'une vente : normale, achat pendant un live, ou enchère de live.
 * Les ventes déjà faites sont retrouvées grâce aux enchères et aux
 * réservations de live.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('origine', 20)->default('normale')->index();
            $table->foreignId('live_session_id')->nullable();
        });

        // Enchères payées automatiquement : liées directement.
        foreach (DB::table('live_encheres')->whereNotNull('transaction_id')->get(['transaction_id', 'live_session_id']) as $e) {
            DB::table('transactions')->where('id', $e->transaction_id)->update(['origine' => 'enchere', 'live_session_id' => $e->live_session_id]);
        }

        // Achats pendant un live (ou enchère payée à la main) : l'acheteur avait une réservation du live sur l'article.
        foreach (DB::table('live_reservations')->get(['listing_id', 'user_id', 'live_session_id', 'created_at']) as $r) {
            $enchere = DB::table('live_encheres')->where('live_session_id', $r->live_session_id)
                ->where('listing_id', $r->listing_id)->where('gagnant_id', $r->user_id)->exists();
            DB::table('transactions')->where('origine', 'normale')
                ->where('listing_id', $r->listing_id)->where('buyer_id', $r->user_id)
                ->where('created_at', '>=', $r->created_at)
                ->update(['origine' => $enchere ? 'enchere' : 'live', 'live_session_id' => $r->live_session_id]);
        }
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['origine', 'live_session_id']);
        });
    }
};
