<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques d'un vendeur pro sur les N derniers jours (7 ou 30) :
 * vues, favoris ajoutés, conversations ouvertes et messages reçus, par
 * annonce et au total, plus les visites de sa page boutique.
 *
 * Totaux anonymes uniquement (RGPD) : jamais qui a vu ou mis en favori.
 * Les vues par jour sont gardées 30 jours (Tendances).
 */
class StatistiquesPro
{
    public const PERIODES = [7, 30];

    /** @return array{totaux: array<string, int>, annonces: Collection, jours: int, depuis: string} */
    public static function calculer(User $pro, int $jours): array
    {
        $jours = in_array($jours, self::PERIODES, true) ? $jours : 7;
        $depuisDate = now()->subDays($jours - 1)->startOfDay();
        $depuis = $depuisDate->toDateString();

        $annonces = DB::table('listings')
            ->where('user_id', $pro->id)
            ->whereIn('status', ['published', 'sold', 'reserved'])
            ->select('id', 'title', 'price', 'status', 'created_at')
            ->get()
            ->keyBy('id');
        $ids = $annonces->keys()->all();

        $vues = $ids ? DB::table('listing_vues_jours')->whereIn('listing_id', $ids)->where('jour', '>=', $depuis)
            ->groupBy('listing_id')->selectRaw('listing_id, SUM(vues) as n')->pluck('n', 'listing_id') : collect();

        $favoris = $ids ? DB::table('favorites')->whereIn('listing_id', $ids)->where('user_id', '!=', $pro->id)
            ->where('created_at', '>=', $depuisDate)
            ->groupBy('listing_id')->selectRaw('listing_id, COUNT(*) as n')->pluck('n', 'listing_id') : collect();

        $messages = $ids ? DB::table('messages')->whereIn('listing_id', $ids)->where('receiver_id', $pro->id)
            ->where('created_at', '>=', $depuisDate)
            ->groupBy('listing_id')->selectRaw('listing_id, COUNT(*) as n, COUNT(DISTINCT sender_id) as c')
            ->get()->keyBy('listing_id') : collect();

        $lignes = $annonces->map(fn ($a) => (object) [
            'id' => $a->id,
            'titre' => $a->title,
            'prix' => (float) $a->price,
            'statut' => $a->status,
            'vues' => (int) ($vues[$a->id] ?? 0),
            'favoris' => (int) ($favoris[$a->id] ?? 0),
            'conversations' => (int) ($messages[$a->id]->c ?? 0),
            'messages' => (int) ($messages[$a->id]->n ?? 0),
        ])
            ->filter(fn ($l) => $l->statut !== 'sold' || $l->vues + $l->favoris + $l->messages > 0)
            ->sortByDesc(fn ($l) => [$l->vues, $l->favoris, $l->conversations])
            ->values();

        // Visites de la page boutique (visiteurs différents, hors le pro lui-même).
        $chemin = parse_url(route('profiles.show', $pro), PHP_URL_PATH);
        $visites = (int) DB::table('analytics_events')
            ->where('path', $chemin)
            ->where('created_at', '>=', $depuisDate)
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $pro->id))
            ->distinct()->count(DB::raw('COALESCE(visitor_id, session_id)'));

        return [
            'jours' => $jours,
            'depuis' => $depuis,
            'annonces' => $lignes,
            'totaux' => [
                'vues' => $lignes->sum('vues'),
                'visites' => $visites,
                'favoris' => $lignes->sum('favoris'),
                'conversations' => $lignes->sum('conversations'),
                'messages' => $lignes->sum('messages'),
                'en_ligne' => $annonces->where('status', 'published')->count(),
            ],
        ];
    }
}
