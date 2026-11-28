<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * D'où vient une vente : « normale », « live » (achat pendant un live) ou
 * « enchere » (enchère de live). Sert à l'admin pour distinguer les ventes.
 */
class OrigineVente
{
    public const LIBELLES = [
        'normale' => '🛒 Normale',
        'live' => '🔴 Live',
        'enchere' => '🔨 Enchère',
    ];

    public const COULEURS = ['normale' => 'gray', 'live' => 'danger', 'enchere' => 'warning'];

    /**
     * Origine d'un achat par carte : l'acheteur a-t-il une réservation de live
     * en cours sur cet article (achat en direct, ou enchère gagnée) ?
     *
     * @return array{origine:string, live_session_id:?int}
     */
    public static function pour(Listing $article, ?User $acheteur): array
    {
        if (! $acheteur) {
            return ['origine' => 'normale', 'live_session_id' => null];
        }

        $reservation = DB::table('live_reservations')
            ->where('listing_id', $article->id)->where('user_id', $acheteur->id)
            ->where('expire_at', '>', now())->latest('id')->first();
        if (! $reservation) {
            return ['origine' => 'normale', 'live_session_id' => null];
        }

        $enchere = DB::table('live_encheres')->where('live_session_id', $reservation->live_session_id)
            ->where('listing_id', $article->id)->where('gagnant_id', $acheteur->id)
            ->where('statut', 'acceptee')->exists();

        return ['origine' => $enchere ? 'enchere' : 'live', 'live_session_id' => (int) $reservation->live_session_id];
    }
}
