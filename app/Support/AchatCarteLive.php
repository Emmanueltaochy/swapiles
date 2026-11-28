<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\LiveSession;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StripePaymentIntentService;
use Illuminate\Support\Facades\DB;

/**
 * Paiement avec la carte enregistrée pendant un live : enchère gagnée ou
 * achat en un geste. Chaque vente va dans le PANIER DU LIVE de l'acheteur,
 * débité en une seule fois à la fin du live.
 *
 * Montant = prix + protection acheteur (+ point relais ou livraison du vendeur
 * selon la remise choisie), calculé par OrderPricing comme un achat normal.
 */
class AchatCarteLive
{
    /**
     * Calcul de la vente, sans rien débiter.
     *
     * @return array{ok:bool, raison:?string, pricing:?OrderPricing, remise:?array, pro:?User}
     */
    public static function preparer(LiveSession $live, Listing $article, User $acheteur, int $itemCents): array
    {
        $non = fn (string $raison) => ['ok' => false, 'raison' => $raison, 'pricing' => null, 'remise' => null, 'pro' => null];

        if (blank($acheteur->encheres_carte_pm) || blank($acheteur->stripe_customer_id)) {
            return $non('carte');
        }
        $remise = LiveRemise::configuree($live) ? LiveRemise::pourVente($live, $acheteur) : null;
        if (LiveRemise::configuree($live) && ! $remise) {
            return $non('remise');
        }
        // Sans réglage du vendeur : remise en main propre au lieu de l'annonce.
        if (! $remise && ! ($article->allows_hand_delivery ?? true)) {
            return $non('main_propre');
        }

        $vendeurPro = ComptePro::annonceDePro($article) ? $article->user : null;
        $itemEuros = round($itemCents / 100, 2);
        $livraison = $remise['livraison'] ?? 0.0;
        $relais = $remise['relais'] ?? 0.0;
        $pricing = $vendeurPro
            ? OrderPricing::proFromEuros($itemEuros, $livraison, $relais, ComptePro::taux($vendeurPro), (bool) ($remise['au_vendeur'] ?? false))
            : OrderPricing::fromEuros($itemEuros, $livraison, $relais);
        if (! $vendeurPro && ($remise['au_vendeur'] ?? false)) {
            $pricing = $pricing->livraisonAuVendeur();
        }
        if (ParrainageService::protectionOfferte($acheteur)) {
            $pricing = $pricing->sansProtection();
        }

        return ['ok' => true, 'raison' => null, 'pricing' => $pricing, 'remise' => $remise, 'pro' => $vendeurPro];
    }

    /**
     * Ajoute la vente au PANIER DU LIVE de l'acheteur : rien n'est débité
     * maintenant. Tout le panier est payé en une fois à la fin du live
     * (voir payerPanier), avec un seul frais fixe Stripe au lieu d'un par article.
     * L'article reste réservé à l'acheteur jusque-là.
     *
     * @return array{transaction:?Transaction, raison:?string}
     */
    public static function ajouterAuPanier(LiveSession $live, Listing $article, User $acheteur, int $itemCents, string $origine): array
    {
        $p = self::preparer($live, $article, $acheteur, $itemCents);
        if (! $p['ok']) {
            return ['transaction' => null, 'raison' => $p['raison']];
        }
        [$pricing, $remise, $vendeurPro] = [$p['pricing'], $p['remise'], $p['pro']];
        $boutique = ! $remise && $vendeurPro && ComptePro::retraitBoutique($vendeurPro);

        $transaction = Transaction::create([
            'listing_id' => $article->id,
            'seller_id' => $article->user_id,
            'buyer_id' => $acheteur->id,
            'amount' => $pricing->aPayerEuros(),
            'commission' => $pricing->commissionEuros(),
            'platform_commission' => $pricing->commissionEuros(),
            'vendeur_pro' => $vendeurPro !== null,
            'code_retrait' => $boutique ? ComptePro::codeRetrait() : null,
            'buyer_protection_fee' => $pricing->protectionEuros(),
            'protection_offerte' => $pricing->protectionOfferteEuros(),
            'credit_utilise' => 0,
            'shipping_fee' => $pricing->shippingEuros(),
            'relay_fee' => $pricing->relayFeeEuros(),
            'relay_merchant_fee' => $remise['relais_commercant'] ?? 0,
            'seller_amount' => $pricing->sellerEuros(),
            'currency' => 'EUR',
            'payment_method' => 'cb',
            'shipping_status' => 'pending',
            'status' => 'pending',
            'origine' => $origine,
            'live_session_id' => $live->id,
            'panier_live' => 'en_attente',
        ] + ($remise['champs'] ?? [
            'delivery_method' => 'hand_delivery',
            'hand_delivery_location' => $boutique ? $vendeurPro->pro_adresse : ($article->hand_delivery_location ?: $article->location_address),
        ]));

        // Réservé à l'acheteur jusqu'au paiement du panier.
        self::reserverJusquauPaiement($live, $article->id, $acheteur->id);

        return ['transaction' => $transaction, 'raison' => null];
    }

    /** Panier du live de l'acheteur, pas encore payé. */
    public static function panier(LiveSession|int $live, User|int $acheteur): \Illuminate\Support\Collection
    {
        return Transaction::query()
            ->where('live_session_id', is_int($live) ? $live : $live->id)
            ->where('buyer_id', is_int($acheteur) ? $acheteur : $acheteur->id)
            ->where('panier_live', 'en_attente')
            ->where('status', 'pending')
            ->orderBy('id')->get();
    }

    /** Résumé affiché à l'acheteur : nombre d'articles et total. */
    public static function resumePanier(LiveSession $live, ?User $acheteur): ?array
    {
        if (! $acheteur) {
            return null;
        }
        $ventes = self::panier($live, $acheteur);
        if ($ventes->isEmpty()) {
            return null;
        }

        return [
            'nb' => $ventes->count(),
            'total_texte' => TableauDeBord::euros(round((float) $ventes->sum(fn ($t) => (float) $t->amount), 2)),
        ];
    }

    /**
     * Paie le panier du live d'un acheteur : UN débit pour tous ses articles.
     * Plusieurs articles deviennent un lot (une commande, un paiement).
     * Si la banque refuse : rien n'est débité, chaque article lui reste
     * réservé 15 minutes pour payer lui-même (puis 2e chance pour les enchères).
     *
     * @return array{ok:bool, nb:int, raison:?string}
     */
    public static function payerPanier(LiveSession $live, User $acheteur): array
    {
        $verrou = \Illuminate\Support\Facades\Cache::lock('panier-live:' . $live->id . ':' . $acheteur->id, 120);
        if (! $verrou->get()) {
            return ['ok' => false, 'nb' => 0, 'raison' => 'en_cours'];
        }

        try {
            $ventes = self::panier($live, $acheteur);
            // Article déjà payé autrement (page de paiement) : jamais deux fois.
            $ventes = $ventes->reject(function (Transaction $t) {
                $dejaPaye = Transaction::where('listing_id', $t->listing_id)->where('id', '!=', $t->id)
                    ->whereIn('status', ['paid', 'completed'])->exists();
                if ($dejaPaye) {
                    $t->update(['status' => 'cancelled', 'panier_live' => 'echec']);
                }

                return $dejaPaye;
            })->values();
            if ($ventes->isEmpty()) {
                return ['ok' => true, 'nb' => 0, 'raison' => null];
            }
            $totalCents = (int) $ventes->sum(fn ($t) => OrderPricing::eurosToCents((float) $t->amount));
            $principale = $ventes->first();

            $resultat = blank($acheteur->encheres_carte_pm) || blank($acheteur->stripe_customer_id)
                ? ['ok' => false, 'pi' => null, 'raison' => 'carte']
                : app(StripePaymentIntentService::class)->debiterHorsSession(
                    $totalCents,
                    $acheteur->stripe_customer_id,
                    $acheteur->encheres_carte_pm,
                    [
                        'transaction_id' => $principale->id,
                        'transaction_ids' => mb_substr($ventes->pluck('id')->implode(','), 0, 450),
                        'nb_articles' => $ventes->count(),
                        'live_session_id' => $live->id,
                        'seller_id' => $principale->seller_id,
                        'buyer_id' => $acheteur->id,
                        'origine' => 'panier_live',
                        // Même panier = même clé : jamais deux débits pour lui.
                        '_cle' => 'panier-live-' . $live->id . '-' . $acheteur->id . '-' . $ventes->pluck('id')->implode('-'),
                    ],
                    $acheteur->email,
                );

            if (! $resultat['ok']) {
                self::echecPanier($live, $acheteur, $ventes, (string) $resultat['raison']);

                return ['ok' => false, 'nb' => $ventes->count(), 'raison' => mb_substr((string) $resultat['raison'], 0, 60)];
            }

            DB::transaction(function () use ($ventes, $acheteur, $resultat) {
                $lotId = null;
                if ($ventes->count() > 1) {
                    $lotId = \App\Models\Lot::create([
                        'buyer_id' => $acheteur->id,
                        'seller_id' => $ventes->first()->seller_id,
                        'nb_articles' => $ventes->count(),
                        'remise_pct' => 0,
                        'remise_montant' => 0,
                    ])->id;
                }
                Transaction::whereIn('id', $ventes->pluck('id'))->update([
                    'stripe_payment_intent_id' => $resultat['pi'],
                    'lot_id' => $lotId,
                    'panier_live' => 'paye',
                ]);
            });
            TransactionPayment::marquerPaye(Transaction::whereIn('id', $ventes->pluck('id'))->get());
            \App\Models\LiveEnchere::whereIn('transaction_id', $ventes->pluck('id'))->update(['statut' => 'payee']);
            DB::table('live_reservations')->whereIn('listing_id', $ventes->pluck('listing_id'))
                ->where('expire_at', '>', now())->update(['expire_at' => now()]);

            $total = TableauDeBord::euros($totalCents / 100);
            \App\Models\Notification::create([
                'user_id' => $acheteur->id,
                'type' => 'live_panier_paye',
                'title' => '💳 Panier du live payé',
                'message' => $ventes->count() . ' article' . ($ventes->count() > 1 ? 's' : '') . ' payé' . ($ventes->count() > 1 ? 's' : '')
                    . ' en une fois : ' . $total . ' avec ta carte ' . ($acheteur->encheres_carte_libelle ?: 'enregistrée') . '. Organise la remise avec le vendeur.',
                'url' => route('account.transactions.show', $principale, absolute: false),
            ]);
            try {
                AdminEvent::notify(
                    'Nouvelle vente validée (panier du live)',
                    $ventes->count() . ' article(s) · ' . $total,
                    route('account.transactions.show', $principale),
                    'sale_completed'
                );
            } catch (\Throwable $ex) {
                report($ex);
            }

            return ['ok' => true, 'nb' => $ventes->count(), 'raison' => null];
        } finally {
            $verrou->release();
        }
    }

    /** Fin du live : chaque acheteur paie son panier. Renvoie le nombre de paniers traités. */
    public static function payerFinDeLive(LiveSession $live): int
    {
        $acheteurs = Transaction::where('live_session_id', $live->id)->where('panier_live', 'en_attente')
            ->where('status', 'pending')->distinct()->pluck('buyer_id');
        foreach ($acheteurs as $id) {
            if ($acheteur = User::find($id)) {
                self::payerPanier($live, $acheteur);
            }
        }

        return $acheteurs->count();
    }

    /**
     * Filet de sécurité (chaque minute) : paniers d'un live terminé, ou
     * en attente depuis plus de HEURES_MAX_PANIER heures (live jamais clôturé).
     */
    public static function payerPaniersEnAttente(): int
    {
        $n = 0;
        $groupes = Transaction::query()->where('panier_live', 'en_attente')->where('status', 'pending')
            ->select('live_session_id', 'buyer_id')->selectRaw('MIN(created_at) as premier')
            ->groupBy('live_session_id', 'buyer_id')->get();
        foreach ($groupes as $g) {
            $live = LiveSession::find($g->live_session_id);
            $ancien = \Illuminate\Support\Carbon::parse($g->premier)->lt(now()->subHours(self::HEURES_MAX_PANIER));
            if (! $live || $live->statut === 'termine' || $ancien) {
                $acheteur = User::find($g->buyer_id);
                if ($live && $acheteur) {
                    self::payerPanier($live, $acheteur);
                    $n++;
                }
            }
        }

        return $n;
    }

    public const HEURES_MAX_PANIER = 2;

    /** La banque a refusé : 15 minutes pour payer soi-même, article par article. */
    private static function echecPanier(LiveSession $live, User $acheteur, \Illuminate\Support\Collection $ventes, string $raison): void
    {
        $limite = now()->addMinutes(LiveEncheres::MINUTES_PAIEMENT);
        foreach ($ventes as $vente) {
            $vente->update(['status' => 'cancelled', 'panier_live' => 'echec']);
            DB::table('live_reservations')->where('listing_id', $vente->listing_id)->where('expire_at', '>', now())->update(['expire_at' => now()]);
            DB::table('live_reservations')->insert([
                'listing_id' => $vente->listing_id, 'user_id' => $acheteur->id, 'live_session_id' => $live->id,
                'expire_at' => $limite, 'created_at' => now(), 'updated_at' => now(),
            ]);
            // Enchère : retour au suivi des paiements (impayé puis 2e chance).
            \App\Models\LiveEnchere::where('transaction_id', $vente->id)->update([
                'statut' => 'acceptee', 'transaction_id' => null, 'paiement_limite_at' => $limite,
                'debit_echec' => mb_substr($raison, 0, 60),
            ]);
            $article = Listing::find($vente->listing_id);
            if ($article) {
                \App\Models\Notification::create([
                    'user_id' => $acheteur->id,
                    'type' => 'live_panier_echec',
                    'title' => '⚠️ Paiement du live refusé par ta banque',
                    'message' => 'Rien n’a été débité. Paie « ' . $article->title . ' » dans les ' . LiveEncheres::MINUTES_PAIEMENT . ' minutes pour le garder.',
                    'url' => route('checkout.show', $article, absolute: false),
                ]);
            }
        }
    }

    /** Réserve l'article à l'acheteur jusqu'au paiement du panier (au plus tard le filet de sécurité). */
    private static function reserverJusquauPaiement(LiveSession $live, int $articleId, int $acheteurId): void
    {
        DB::table('live_reservations')->where('listing_id', $articleId)->where('expire_at', '>', now())->update(['expire_at' => now()]);
        DB::table('live_reservations')->insert([
            'listing_id' => $articleId,
            'user_id' => $acheteurId,
            'live_session_id' => $live->id,
            'expire_at' => now()->addHours(self::HEURES_MAX_PANIER + 1),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Ce que l'acheteur voit avant de confirmer un achat en un geste. */
    public static function devis(LiveSession $live, Listing $article, User $acheteur): array
    {
        $p = self::preparer($live, $article, $acheteur, (int) round((float) $article->price * 100));
        if (! $p['ok']) {
            return ['ok' => false, 'raison' => $p['raison']];
        }
        $pr = $p['pricing'];
        $lignes = [['Prix', TableauDeBord::euros($pr->itemEuros())]];
        if ($pr->protectionEuros() > 0) {
            $lignes[] = ['Protection acheteur', TableauDeBord::euros($pr->protectionEuros())];
        }
        if ($pr->relayFeeEuros() > 0) {
            $lignes[] = ['Point relais', TableauDeBord::euros($pr->relayFeeEuros())];
        }
        if ($pr->shippingEuros() > 0) {
            $lignes[] = ['Livraison par le vendeur', TableauDeBord::euros($pr->shippingEuros())];
        }

        $panier = self::resumePanier($live, $acheteur);

        return [
            'ok' => true,
            'titre' => $article->title,
            'lignes' => $lignes,
            'total_texte' => TableauDeBord::euros($pr->aPayerEuros()),
            'panier_texte' => $panier ? 'Déjà dans ton panier du live : ' . $panier['nb'] . ' article' . ($panier['nb'] > 1 ? 's' : '') . ' · ' . $panier['total_texte'] : null,
            'carte' => $acheteur->encheres_carte_libelle ?: 'ta carte',
            'remise' => LiveRemise::configuree($live)
                ? LiveRemise::libelleChoix($live, LiveRemise::choix($live, $acheteur))
                : '🤝 Main propre : ' . ($article->hand_delivery_location ?: $article->location_address ?: 'à convenir avec le vendeur'),
        ];
    }
}
