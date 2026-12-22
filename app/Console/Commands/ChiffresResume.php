<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Models\Transaction;
use App\Models\User;
use App\Support\ComptePro;
use App\Support\Croissance;
use App\Support\TableauDeBord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Résumé chiffré de la place de marché (totaux anonymes, aucune donnée
 * personnelle) : croissance par mois, offre et demande, visibilité des
 * annonces, vendeurs pros, lives, Shopify. Sert à décider des offres payantes.
 *
 * --journal : chiffres en caractères pleine chasse (０１２３…), car le journal
 * GitHub masque tout « 3 » (une valeur secrète vaut 3).
 */
class ChiffresResume extends Command
{
    protected $signature = 'chiffres:resume {--mois=6} {--journal}';

    protected $description = 'Chiffres clés de Swap’Îles (anonymes)';

    public function handle(): int
    {
        $l = fn (string $texte) => $this->line('    ' . ($this->option('journal') ? strtr($texte, array_combine(range(0, 9), ['０', '１', '２', '３', '４', '５', '６', '７', '８', '９'])) : $texte));
        $n = fn ($v) => number_format((float) $v, 0, ',', ' ');
        $e = fn ($v) => number_format((float) $v, 2, ',', ' ') . ' €';

        $l('— Par mois (visiteurs uniques · inscriptions · annonces créées · ventes en ligne · volume · revenus Swap’Îles · panier moyen · ventes déclarées · acheteurs · fidélité)');
        foreach (array_reverse(array_slice(Croissance::mois((int) $this->option('mois')), 0, (int) $this->option('mois'))) as $m) {
            $l(sprintf('%s%s : %s visiteurs (%s/jour) · %s inscrits · %s annonces · %s ventes · %s · revenus %s · panier %s · %s déclarées · %s acheteurs · fidélité %s',
                $m['libelle'], $m['en_cours'] ? ' (en cours)' : '', $n($m['visiteurs']), $n($m['visiteurs_jour']), $n($m['inscriptions']), $n($m['annonces']),
                $n($m['ventes']), $e($m['volume']), $e($m['revenus']), $e($m['panier_moyen']), $n($m['ventes_declarees']), $n($m['acheteurs']),
                $m['fidelite'] === null ? '—' : str_replace('.', ',', (string) $m['fidelite']) . ' %'));
        }

        $d30 = now()->subDays(30);
        $d7 = now()->subDays(7)->toDateString();
        $enLigne = Listing::where('status', 'published');
        $nbEnLigne = (clone $enLigne)->count();
        $vendeursActifs = (clone $enLigne)->distinct()->count('user_id');

        $l('— Membres');
        $l('Inscrits : ' . $n(User::count()) . ' · connectés au moins une fois ces 30 jours : '
            . $n(DB::table('analytics_events')->where('created_at', '>=', $d30)->whereNotNull('user_id')->distinct()->count('user_id'))
            . ' · téléphones avec l’appli (90 j) : ' . $n(Schema::hasTable('device_tokens') ? DB::table('device_tokens')->where('last_seen_at', '>=', now()->subDays(90))->count() : 0));

        $l('— Offre (annonces)');
        $l('En ligne : ' . $n($nbEnLigne) . ' · vendeurs avec au moins une annonce en ligne : ' . $n($vendeursActifs)
            . ' · moyenne ' . number_format($vendeursActifs ? $nbEnLigne / $vendeursActifs : 0, 1, ',', ' ') . ' annonce(s) par vendeur'
            . ' · prix médian ' . $e($this->mediane((clone $enLigne)->pluck('price')->map(fn ($p) => (float) $p)->all())));
        $parVendeur = (clone $enLigne)->groupBy('user_id')->selectRaw('COUNT(*) as n')->pluck('n')->sortDesc()->values();
        $top10 = (int) $parVendeur->take(max(1, (int) ceil($parVendeur->count() / 10)))->sum();
        $l('Les 10 % de vendeurs les plus actifs ont ' . $n($nbEnLigne ? $top10 / $nbEnLigne * 100 : 0) . ' % des annonces · vendeurs avec 20 annonces ou plus : ' . $n($parVendeur->filter(fn ($v) => $v >= 20)->count()));

        $l('— Visibilité (7 derniers jours, annonces en ligne)');
        $vues = DB::table('listing_vues_jours')->where('jour', '>=', $d7)->groupBy('listing_id')->selectRaw('listing_id, SUM(vues) as v')->pluck('v', 'listing_id');
        $vuesEnLigne = (clone $enLigne)->pluck('id')->map(fn ($id) => (int) ($vues[$id] ?? 0));
        $l('Vues au total : ' . $n($vuesEnLigne->sum()) . ' · médiane par annonce : ' . $n($this->mediane($vuesEnLigne->all()))
            . ' · annonces à 0 vue : ' . $n($vuesEnLigne->filter(fn ($v) => $v === 0)->count()) . ' (' . $n($nbEnLigne ? $vuesEnLigne->filter(fn ($v) => $v === 0)->count() / $nbEnLigne * 100 : 0) . ' %)'
            . ' · moins de 5 vues : ' . $n($vuesEnLigne->filter(fn ($v) => $v < 5)->count()));
        $l('Favoris ajoutés (30 j) : ' . $n(DB::table('favorites')->where('created_at', '>=', $d30)->count())
            . ' · conversations ouvertes (30 j) : ' . $n(DB::table('messages')->where('created_at', '>=', $d30)->distinct()->count(DB::raw(DB::getDriverName() === 'sqlite' ? "listing_id || '-' || sender_id" : "CONCAT(listing_id, '-', sender_id)")))
            . ' · recherches (30 j) : ' . $n(Schema::hasTable('search_logs') ? DB::table('search_logs')->where('created_at', '>=', $d30)->count() : 0));
        $ventes30 = Transaction::whereIn('status', TableauDeBord::STATUTS_VENDUS)->where('created_at', '>=', $d30);
        $l('Annonces vendues (30 j, en ligne + déclarées) : ' . $n((clone $ventes30)->count()) . ' · taux de vente du stock en ligne : '
            . number_format($nbEnLigne ? (clone $ventes30)->count() / $nbEnLigne * 100 : 0, 1, ',', ' ') . ' % par mois');

        $l('— Vendeurs pros, lives, Shopify');
        $pros = User::whereNotNull('pro_valide_at')->get()->filter(fn ($u) => ComptePro::estPro($u));
        $idsPros = $pros->pluck('id');
        $l('Pros validés : ' . $n($pros->count()) . ' · annonces en ligne des pros : ' . $n((clone $enLigne)->whereIn('user_id', $idsPros)->count())
            . ' · ventes des pros (30 j) : ' . $n((clone $ventes30)->whereIn('seller_id', $idsPros)->count())
            . ' · volume pros (30 j) : ' . $e((clone $ventes30)->whereIn('seller_id', $idsPros)->sum('amount')));
        $l('Boutiques Shopify reliées : ' . $n(Schema::hasTable('shopify_boutiques') ? DB::table('shopify_boutiques')->whereNotNull('connectee_at')->count() : 0)
            . ' · membres autorisés au live : ' . $n(Schema::hasColumn('users', 'live_autorise') ? User::where('live_autorise', true)->count() : 0)
            . ' · lives terminés (90 j) : ' . $n(DB::table('live_sessions')->where('created_at', '>=', now()->subDays(90))->whereNotNull('demarre_at')->count())
            . ' · spectateurs max cumulés (90 j) : ' . $n(DB::table('live_sessions')->where('created_at', '>=', now()->subDays(90))->sum('spectateurs_max'))
            . ' · demandes de live en attente : ' . $n(Schema::hasTable('live_demandes') ? DB::table('live_demandes')->count() : 0));

        return self::SUCCESS;
    }

    private function mediane(array $valeurs): float
    {
        if (! $valeurs) {
            return 0;
        }
        sort($valeurs);
        $m = intdiv(count($valeurs), 2);

        return count($valeurs) % 2 ? (float) $valeurs[$m] : ((float) $valeurs[$m - 1] + (float) $valeurs[$m]) / 2;
    }
}
