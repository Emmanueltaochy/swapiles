<?php

namespace App\Support;

use App\Models\LiveSession;
use App\Models\RelayPoint;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Remise des articles gagnés pendant un live.
 *
 * Le vendeur propose un ou plusieurs modes :
 *  - « rdv »       : rendez-vous à un lieu et une heure (gratuit) ;
 *  - « relais »    : point relais de l'île (frais de point relais habituels) ;
 *  - « livraison » : il livre lui-même, gratuitement ou à un prix fixe, payé
 *                    UNE fois par live même si l'acheteur gagne plusieurs articles.
 *
 * L'acheteur voit ces modes (et la liste des points relais) avant d'enchérir,
 * et choisit le sien une fois par live, avant sa première offre.
 */
class LiveRemise
{
    public const MODES = ['rdv', 'relais', 'livraison'];

    /** Le vendeur a-t-il réglé la remise pour ce live ? */
    public static function configuree(LiveSession $live): bool
    {
        return self::modes($live) !== [];
    }

    /** Modes proposés, avec leurs détails. */
    public static function modes(LiveSession $live): array
    {
        $modes = [];
        if (filled($live->remise_rdv_lieu)) {
            $modes['rdv'] = ['lieu' => $live->remise_rdv_lieu, 'quand' => $live->remise_rdv_quand];
        }
        if ($live->remise_relais && self::pointsRelais($live)->isNotEmpty()) {
            $modes['relais'] = ['frais' => self::fraisRelais()];
        }
        if ($live->remise_livraison) {
            $modes['livraison'] = ['prix' => (float) $live->remise_livraison_prix, 'zone' => $live->remise_livraison_zone];
        }

        return $modes;
    }

    public static function fraisRelais(): float
    {
        return max(0.0, (float) config('pricing.relay_fee', 3.00));
    }

    /** Points relais proposés : ceux que le vendeur accepte, sinon tous ceux de son île. */
    public static function pointsRelais(LiveSession $live): Collection
    {
        if (! config('features.relay_points') || ! $live->vendeur) {
            return collect();
        }
        $territoire = $live->vendeur->territoire;
        $choisis = $live->vendeur->acceptedRelayPoints()->get()
            ->where('is_active', true)->where('territoire', $territoire)->values();

        return $choisis->isNotEmpty() ? $choisis : RelayPoint::activeForTerritoire($territoire);
    }

    /** Résumé court pour l'écran du live (« 🤝 RDV … · 📦 Point relais · 🚗 Livraison 5 € »). */
    public static function resume(LiveSession $live): ?string
    {
        $parts = [];
        foreach (self::modes($live) as $mode => $d) {
            $parts[] = match ($mode) {
                'rdv' => '🤝 RDV ' . trim($d['quand'] . ' · ' . $d['lieu'], ' ·'),
                'relais' => '📦 Point relais',
                'livraison' => '🚗 Livraison ' . ($d['prix'] > 0 ? TableauDeBord::euros($d['prix']) : 'offerte'),
            };
        }

        return $parts ? implode('  ·  ', $parts) : null;
    }

    /** Choix de l'acheteur pour ce live (ou null). */
    public static function choix(LiveSession $live, ?User $user): ?object
    {
        if (! $user) {
            return null;
        }

        return DB::table('live_remises')->where('live_session_id', $live->id)->where('user_id', $user->id)->first();
    }

    /** Libellé du choix d'un acheteur (« Point relais : Épicerie Chez Paul, Saint-Pierre »). */
    public static function libelleChoix(LiveSession $live, ?object $choix): ?string
    {
        if (! $choix) {
            return null;
        }

        return match ($choix->mode) {
            'rdv' => '🤝 Rendez-vous : ' . trim($live->remise_rdv_quand . ' · ' . $live->remise_rdv_lieu, ' ·'),
            'relais' => '📦 Point relais : ' . (($p = RelayPoint::find($choix->relay_point_id)) ? $p->name . ', ' . $p->city : '—'),
            'livraison' => '🚗 Livraison : ' . $choix->adresse . ', ' . $choix->code_postal . ' ' . $choix->ville,
            default => null,
        };
    }

    /**
     * Enregistre le choix de l'acheteur. Renvoie null si c'est bon, sinon un
     * message d'erreur à afficher.
     */
    public static function choisir(LiveSession $live, User $user, array $data): ?string
    {
        $modes = self::modes($live);
        $mode = $data['mode'] ?? null;
        if (! isset($modes[$mode])) {
            return 'Choisis un mode de remise proposé par le vendeur.';
        }

        $ligne = ['mode' => $mode, 'relay_point_id' => null, 'nom' => null, 'telephone' => null, 'adresse' => null, 'code_postal' => null, 'ville' => null];

        if ($mode === 'relais') {
            $point = self::pointsRelais($live)->firstWhere('id', (int) ($data['relay_point_id'] ?? 0));
            if (! $point) {
                return 'Choisis un point relais dans la liste.';
            }
            $ligne['relay_point_id'] = $point->id;
        }

        if ($mode === 'livraison') {
            foreach (['nom' => 'ton nom', 'telephone' => 'ton téléphone', 'adresse' => 'ton adresse', 'code_postal' => 'ton code postal', 'ville' => 'ta ville'] as $champ => $libelle) {
                if (blank($data[$champ] ?? null)) {
                    return 'Indique ' . $libelle . ' pour la livraison.';
                }
                $ligne[$champ] = mb_substr(trim((string) $data[$champ]), 0, $champ === 'adresse' ? 255 : 120);
            }
        }

        DB::table('live_remises')->updateOrInsert(
            ['live_session_id' => $live->id, 'user_id' => $user->id],
            $ligne + ['updated_at' => now(), 'created_at' => now()],
        );

        return null;
    }

    /**
     * Champs de la vente (Transaction) et frais selon le choix de l'acheteur.
     * La livraison du vendeur n'est payée qu'une fois par live.
     *
     * @return array{champs:array, livraison:float, relais:float, relais_commercant:float, au_vendeur:bool}|null
     */
    public static function pourVente(LiveSession $live, User $acheteur): ?array
    {
        $choix = self::choix($live, $acheteur);
        $modes = self::modes($live);
        if (! $choix || ! isset($modes[$choix->mode])) {
            return null;
        }

        return match ($choix->mode) {
            'rdv' => [
                'champs' => [
                    'delivery_method' => 'hand_delivery',
                    'hand_delivery_location' => mb_substr(trim($live->remise_rdv_lieu . ' — ' . $live->remise_rdv_quand, ' —'), 0, 255),
                ],
                'livraison' => 0.0, 'relais' => 0.0, 'relais_commercant' => 0.0, 'au_vendeur' => false,
            ],
            // Point relais : frais payés une fois par live, un seul code pour tout le colis.
            'relais' => (function () use ($live, $acheteur, $choix) {
                $deja = self::fraisDejaPortes($live, $acheteur, 'relay', 'relay_fee');
                $memePoint = $deja && (int) $deja->relay_point_id === (int) $choix->relay_point_id;

                return [
                    'champs' => [
                        'delivery_method' => 'relay',
                        'relay_point_id' => $choix->relay_point_id,
                        'relay_status' => 'awaiting_deposit',
                        'relay_pickup_code' => $memePoint && $deja->relay_pickup_code ? $deja->relay_pickup_code : self::codeRetrait(),
                    ],
                    'livraison' => 0.0,
                    'relais' => $memePoint ? 0.0 : self::fraisRelais(),
                    'relais_commercant' => $memePoint ? 0.0 : min(self::fraisRelais(), max(0.0, (float) config('pricing.relay_merchant_fee', 1.00))),
                    'au_vendeur' => false,
                ];
            })(),
            'livraison' => [
                'champs' => [
                    'delivery_method' => 'livraison_pro',
                    'buyer_full_name' => $choix->nom,
                    'buyer_phone' => $choix->telephone,
                    'shipping_address_line1' => $choix->adresse,
                    'shipping_postal_code' => $choix->code_postal,
                    'shipping_city' => $choix->ville,
                ],
                'livraison' => self::livraisonDejaPayee($live, $acheteur) ? 0.0 : (float) $live->remise_livraison_prix,
                'relais' => 0.0, 'relais_commercant' => 0.0, 'au_vendeur' => true,
            ],
        };
    }

    /**
     * Vente de ce live à cet acheteur, déjà payée ou dans son panier, qui
     * porte déjà les frais de ce mode de remise (livraison ou point relais).
     */
    private static function fraisDejaPortes(LiveSession $live, User $acheteur, string $methode, string $colonne): ?object
    {
        return DB::table('transactions')->where('live_session_id', $live->id)->where('buyer_id', $acheteur->id)
            ->where('delivery_method', $methode)->where($colonne, '>', 0)
            ->where(fn ($q) => $q->whereIn('status', ['paid', 'completed'])
                ->orWhere(fn ($p) => $p->where('status', 'pending')->where('panier_live', 'en_attente')))
            ->orderBy('id')->first();
    }

    /** L'acheteur a-t-il déjà payé (ou mis au panier) la livraison du vendeur pendant ce live ? */
    public static function livraisonDejaPayee(LiveSession $live, User $acheteur): bool
    {
        return self::fraisDejaPortes($live, $acheteur, 'livraison_pro', 'shipping_fee') !== null;
    }

    /** Code de retrait au point relais (sans caractères ambigus). */
    private static function codeRetrait(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
