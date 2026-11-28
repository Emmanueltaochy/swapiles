<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\LiveEnchere;
use App\Models\LiveOffre;
use App\Models\LiveSession;
use App\Models\Notification;
use App\Models\Transaction;
use App\Services\StripePaymentIntentService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Enchères pendant les lives.
 *
 * « Courtage en ligne » (art. L321-3 du Code de commerce) : Swap'Îles ne
 * prononce pas d'adjudication. Le compte à rebours désigne la MEILLEURE
 * OFFRE ; c'est le vendeur qui accepte la vente. Le gagnant a enregistré sa
 * carte avant d'enchérir : elle est débitée dès l'acceptation (prix + protection
 * acheteur, remise en main propre). Si la banque refuse ou demande une
 * validation, il paie lui-même dans les 15 minutes. Montants en centimes.
 */
class LiveEncheres
{
    /** Offre dans les dernières secondes : le chrono repart à cette valeur. */
    public const PROLONGATION = 10;

    public const DUREES = [30, 60, 120];

    public const PAS = [100, 200, 500, 1000];

    /** Délai pour payer après l'acceptation du vendeur. */
    public const MINUTES_PAIEMENT = 15;

    /** Enchères gagnées puis non payées : au-delà, plus d'enchères. */
    public const IMPAYES_MAX = 2;

    public static function euros(int $centimes): string
    {
        return TableauDeBord::euros($centimes / 100);
    }

    public static function centimes(mixed $euros): int
    {
        return (int) round(((float) str_replace(',', '.', (string) $euros)) * 100);
    }

    /** Peut-il enchérir ? Renvoie null si oui, sinon la raison (clé). */
    public static function refus(?User $user, LiveSession $live): ?string
    {
        return match (true) {
            ! $user => 'connexion',
            $user->is_banned => 'interdit',
            ! LiveAcces::encheres($user) => 'test',
            $live->estVendeur($user) => 'vendeur',
            (int) $user->encheres_impayees >= self::IMPAYES_MAX => 'impayes',
            self::carteObligatoire() && blank($user->encheres_carte_pm) => 'carte',
            LiveRemise::configuree($live) && ! LiveRemise::choix($live, $user) => 'remise',
            $user->encheres_conditions_at === null => 'conditions',
            default => null,
        };
    }

    public const MESSAGES_REFUS = [
        'connexion' => 'Connecte-toi pour enchérir.',
        'interdit' => 'Ton compte ne peut pas enchérir.',
        'test' => 'Les enchères sont en test : elles arrivent très bientôt pour tout le monde 🔨',
        'vendeur' => 'Tu ne peux pas enchérir sur tes propres articles.',
        'impayes' => 'Tu as gagné deux enchères sans payer : tu ne peux plus enchérir.',
        'conditions' => 'Accepte d’abord la règle des enchères.',
        'carte' => 'Enregistre d’abord ta carte pour enchérir.',
        'remise' => 'Choisis d’abord comment récupérer tes articles.',
        'trop_bas' => 'Quelqu’un a déjà fait cette offre : propose un peu plus.',
        'trop_haut' => 'Cette offre est trop élevée d’un coup.',
        'deja_en_tete' => 'Tu es déjà en tête 🎉',
        'terminee' => 'L’enchère est terminée.',
        'pas_enchere' => 'Cet article n’est pas en vente aux enchères.',
        'deja_lancee' => 'L’enchère de cet article a déjà eu lieu.',
    ];

    /** Carte enregistrée obligatoire avant d'enchérir (débit automatique du gagnant). */
    public static function carteObligatoire(): bool
    {
        return (bool) config('live.encheres_carte', true);
    }

    // --- Vendeur -------------------------------------------------------------------

    /** Lance l'enchère d'un article du live (une seule à la fois). */
    public static function lancer(LiveSession $live, Listing $article, int $depart, int $pas, int $duree, bool $mortSubite = false): LiveEnchere
    {
        abort_unless($live->enDirect(), 409, 'Le live n’est pas en direct.');
        abort_unless(LiveAcces::encheres($live->vendeur), 403, 'Les enchères sont en test.');
        abort_unless($live->articles()->whereKey($article->id)->exists(), 404);
        abort_unless($article->status === 'published', 409, 'Article déjà vendu.');
        // Le gagnant paie en ligne : sans paiement en ligne, il ne pourrait pas régler.
        abort_unless($article->isOnlinePayable(), 409, 'Cet article n’accepte pas le paiement en ligne : impossible de le mettre aux enchères.');
        abort_if(LiveService::reservePourUnAutre($article, null), 409, 'Article en cours d’achat.');
        abort_if(self::active($live) !== null, 409, 'Une enchère est déjà en cours.');

        $depart = max(100, $depart);
        $pas = in_array($pas, self::PAS, true) ? $pas : 100;
        $duree = in_array($duree, self::DUREES, true) ? $duree : 30;

        return DB::transaction(function () use ($live, $article, $depart, $pas, $duree, $mortSubite) {
            $enchere = LiveEnchere::create([
                'live_session_id' => $live->id,
                'listing_id' => $article->id,
                'statut' => 'en_cours',
                'prix_depart' => $depart,
                'pas' => $pas,
                'prix_actuel' => $depart,
                'nb_offres' => 0,
                'mort_subite' => $mortSubite,
                'duree_secondes' => $duree,
                'fin_at' => now()->addSeconds($duree),
                'prix_annonce_origine' => $article->price,
            ]);

            // Pré-enchères : la plus haute (au moins le prix de départ) prend la tête.
            $pres = LiveOffre::query()->where('live_session_id', $live->id)->where('listing_id', $article->id)
                ->where('type', 'pre')->whereNull('live_enchere_id')->where('montant', '>=', $depart)
                ->where('user_id', '!=', $live->user_id)
                ->orderByDesc('montant')->orderBy('id')->get();
            if ($pres->isNotEmpty()) {
                LiveOffre::whereIn('id', $pres->pluck('id'))->update(['live_enchere_id' => $enchere->id]);
                $enchere->forceFill([
                    'prix_actuel' => $pres->first()->montant,
                    'meneur_id' => $pres->first()->user_id,
                    'nb_offres' => $pres->count(),
                ])->save();
            }

            $live->articles()->updateExistingPivot($article->id, ['visible' => true, 'mode' => 'enchere']);
            $live->forceFill(['article_epingle_id' => $article->id])->save();
            LiveService::message($live, null, '🔨 Enchère lancée : « ' . $article->title . ' » à partir de ' . self::euros($depart), 'enchere', $article->id);

            return $enchere;
        });
    }

    /** Fin du compte à rebours : on désigne la meilleure offre (le vendeur décide ensuite). */
    public static function cloturerSiFini(LiveEnchere $enchere): LiveEnchere
    {
        if ($enchere->statut !== 'en_cours' || ! $enchere->fin_at || $enchere->fin_at->isFuture()) {
            return $enchere;
        }

        return DB::transaction(function () use ($enchere) {
            $e = LiveEnchere::whereKey($enchere->id)->lockForUpdate()->first();
            if ($e->statut !== 'en_cours' || $e->fin_at->isFuture()) {
                return $e;
            }
            // Une seule clôture, même si plusieurs écrans arrivent en même temps.
            if (LiveEnchere::whereKey($e->id)->where('statut', 'en_cours')->update(['statut' => 'cloture']) === 0) {
                return $e->fresh();
            }

            $live = $e->live;
            if ($e->nb_offres === 0 || ! $e->meneur_id) {
                $e->forceFill(['statut' => 'sans_offre'])->save();
                LiveService::message($live, null, '⏱ Fin de l’enchère : pas d’offre cette fois.', 'enchere', $e->listing_id);
            } else {
                $e->forceFill(['statut' => 'terminee', 'gagnant_id' => $e->meneur_id, 'prix_gagnant' => $e->prix_actuel])->save();
                LiveService::message($live, null, '⏱ Fin ! Meilleure offre : ' . self::euros($e->prix_actuel) . ' par ' . ($e->meneur->name ?? 'un membre') . '. Le vendeur valide la vente.', 'enchere', $e->listing_id);
            }

            return $e;
        });
    }

    /** Le vendeur accepte la meilleure offre : le gagnant a 15 minutes pour payer. */
    public static function accepter(LiveEnchere $enchere): LiveEnchere
    {
        $enchere = self::cloturerSiFini($enchere);
        abort_unless($enchere->statut === 'terminee' && $enchere->gagnant_id, 409, 'Rien à accepter.');

        $e = DB::transaction(function () use ($enchere) {
            $e = LiveEnchere::whereKey($enchere->id)->lockForUpdate()->first();
            abort_unless($e->statut === 'terminee', 409);
            self::reserverPourGagnant($e, (int) $e->gagnant_id, (int) $e->prix_gagnant);
            LiveService::message($e->live, null, '🏆 Vendu à ' . ($e->gagnant->name ?? 'un membre') . ' pour ' . self::euros((int) $e->prix_gagnant) . ' !', 'vente', $e->listing_id);

            return $e;
        });

        // Hors du verrou : appel à la banque.
        self::conclure($e);

        return $e->fresh();
    }

    public static function refuser(LiveEnchere $enchere): LiveEnchere
    {
        $enchere = self::cloturerSiFini($enchere);
        abort_unless($enchere->statut === 'terminee', 409, 'Rien à refuser.');
        $enchere->forceFill(['statut' => 'refusee'])->save();
        LiveService::message($enchere->live, null, 'Le vendeur garde cet article pour l’instant.', 'enchere', $enchere->listing_id);

        return $enchere;
    }

    /** Prix de l'annonce = prix gagnant, article réservé au gagnant, qui est prévenu. */
    private static function reserverPourGagnant(LiveEnchere $e, int $userId, int $prix): void
    {
        $article = Listing::whereKey($e->listing_id)->lockForUpdate()->first();
        // Sans événement de modèle : ce n'est pas une baisse de prix à annoncer.
        $article->forceFill(['price' => round($prix / 100, 2)])->saveQuietly();

        $limite = now()->addMinutes(self::MINUTES_PAIEMENT);
        DB::table('live_reservations')->where('listing_id', $article->id)->where('expire_at', '>', now())->update(['expire_at' => now()]);
        DB::table('live_reservations')->insert([
            'listing_id' => $article->id,
            'user_id' => $userId,
            'live_session_id' => $e->live_session_id,
            'expire_at' => $limite,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $e->forceFill([
            'statut' => 'acceptee',
            'gagnant_id' => $userId,
            'prix_gagnant' => $prix,
            'accepte_at' => now(),
            'paiement_limite_at' => $limite,
            'debit_echec' => null,
        ])->save();
    }

    /**
     * Après l'acceptation : débit automatique de la carte du gagnant, puis
     * notification (payé, ou « paie dans les 15 minutes » si la banque a dit non).
     */
    private static function conclure(LiveEnchere $e): void
    {
        $e = $e->fresh(['gagnant', 'article']);
        $article = $e->article;
        if (! $article || ! $e->gagnant) {
            return;
        }

        $transaction = self::debiterGagnant($e, $e->gagnant, $article);
        $prix = self::euros((int) $e->prix_gagnant);

        Notification::create($transaction ? [
            'user_id' => $e->gagnant_id,
            'type' => 'live_enchere_gagnee',
            'title' => '🏆 Tu as remporté l’enchère !',
            'message' => '« ' . $article->title . ' » pour ' . $prix . ' : payé avec ta carte ' . ($e->gagnant->encheres_carte_libelle ?: 'enregistrée')
                . ' (' . TableauDeBord::euros((float) $transaction->amount) . ' avec la protection acheteur). Organise la remise avec le vendeur.',
            'url' => route('account.transactions.show', $transaction, absolute: false),
        ] : [
            'user_id' => $e->gagnant_id,
            'type' => 'live_enchere_gagnee',
            'title' => '🏆 Tu as remporté l’enchère !',
            'message' => '« ' . $article->title . ' » pour ' . $prix . '. Paie dans les ' . self::MINUTES_PAIEMENT . ' minutes pour le garder.',
            'url' => route('checkout.show', $article, absolute: false),
        ]);
    }

    /**
     * Débite la carte enregistrée du gagnant : prix gagnant + protection
     * acheteur (comme un achat normal), remise en main propre. Renvoie la
     * vente payée, ou null (rien n'a été débité).
     */
    public static function debiterGagnant(LiveEnchere $e, User $gagnant, Listing $article): ?Transaction
    {
        if (! self::carteObligatoire() || blank($gagnant->encheres_carte_pm) || blank($gagnant->stripe_customer_id)) {
            $e->forceFill(['debit_echec' => 'pas_de_carte'])->save();

            return null;
        }
        // Remise choisie par l'acheteur pour ce live (rendez-vous, point relais, livraison).
        $live = $e->live;
        $remise = LiveRemise::configuree($live) ? LiveRemise::pourVente($live, $gagnant) : null;
        if (LiveRemise::configuree($live) && ! $remise) {
            $e->forceFill(['debit_echec' => 'pas_de_remise'])->save();

            return null;
        }
        // Sans réglage du vendeur : remise en main propre au lieu de l'annonce.
        if (! $remise && ! ($article->allows_hand_delivery ?? true)) {
            $e->forceFill(['debit_echec' => 'pas_main_propre'])->save();

            return null;
        }

        $vendeurPro = ComptePro::annonceDePro($article) ? $article->user : null;
        $itemEuros = round((int) $e->prix_gagnant / 100, 2);
        $livraison = $remise['livraison'] ?? 0.0;
        $relais = $remise['relais'] ?? 0.0;
        $pricing = $vendeurPro
            ? OrderPricing::proFromEuros($itemEuros, $livraison, $relais, ComptePro::taux($vendeurPro), (bool) ($remise['au_vendeur'] ?? false))
            : OrderPricing::fromEuros($itemEuros, $livraison, $relais);
        if (! $vendeurPro && ($remise['au_vendeur'] ?? false)) {
            $pricing = $pricing->livraisonAuVendeur();
        }
        if (! $vendeurPro && ParrainageService::protectionOfferte($gagnant)) {
            $pricing = $pricing->sansProtection();
        }
        $boutique = ! $remise && $vendeurPro && ComptePro::retraitBoutique($vendeurPro);

        $transaction = Transaction::create([
            'listing_id' => $article->id,
            'seller_id' => $article->user_id,
            'buyer_id' => $gagnant->id,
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
            'origine' => 'enchere',
            'live_session_id' => $e->live_session_id,
        ] + ($remise['champs'] ?? [
            'delivery_method' => 'hand_delivery',
            'hand_delivery_location' => $boutique ? $vendeurPro->pro_adresse : ($article->hand_delivery_location ?: $article->location_address),
        ]));

        $resultat = app(StripePaymentIntentService::class)->debiterHorsSession(
            $pricing->aPayerCents(),
            $gagnant->stripe_customer_id,
            $gagnant->encheres_carte_pm,
            [
                'transaction_id' => $transaction->id,
                'listing_id' => $article->id,
                'seller_id' => $article->user_id,
                'buyer_id' => $gagnant->id,
                'delivery_method' => $transaction->delivery_method,
                'live_enchere_id' => $e->id,
            ],
            $gagnant->email,
        );

        if (! $resultat['ok']) {
            $transaction->update(['status' => 'cancelled']);
            $e->forceFill(['debit_echec' => mb_substr((string) $resultat['raison'], 0, 60)])->save();

            return null;
        }

        $transaction->update(['stripe_payment_intent_id' => $resultat['pi']]);
        TransactionPayment::marquerPaye(collect([$transaction->fresh()]));
        DB::table('live_reservations')->where('listing_id', $article->id)->where('expire_at', '>', now())->update(['expire_at' => now()]);
        $e->forceFill(['statut' => 'payee', 'transaction_id' => $transaction->id, 'debit_echec' => null])->save();

        try {
            AdminEvent::notify(
                'Nouvelle vente validée (enchère live)',
                'Vente de ' . TableauDeBord::euros((float) $transaction->amount) . ' : ' . $article->title,
                route('account.transactions.show', $transaction),
                'sale_completed'
            );
        } catch (\Throwable $ex) {
            report($ex);
        }

        return $transaction->fresh();
    }

    // --- Spectateurs ---------------------------------------------------------------

    /**
     * Offre d'un spectateur. $montant null = offre minimale (bouton rapide).
     *
     * @return array{ok:bool, erreur:?string, minimum:int}
     */
    public static function encherir(LiveEnchere $enchere, User $user, ?int $montant = null): array
    {
        $enchere = self::cloturerSiFini($enchere);
        if ($refus = self::refus($user, $enchere->live)) {
            return ['ok' => false, 'erreur' => $refus, 'minimum' => $enchere->offreMinimale()];
        }

        return DB::transaction(function () use ($enchere, $user, $montant) {
            $e = LiveEnchere::whereKey($enchere->id)->lockForUpdate()->first();
            $minimum = $e->offreMinimale();

            if ($e->statut !== 'en_cours' || $e->fin_at->isPast()) {
                return ['ok' => false, 'erreur' => 'terminee', 'minimum' => $minimum];
            }
            if ((int) $e->meneur_id === (int) $user->id) {
                return ['ok' => false, 'erreur' => 'deja_en_tete', 'minimum' => $minimum];
            }

            $montant ??= $minimum;
            if ($montant < $minimum) {
                return ['ok' => false, 'erreur' => 'trop_bas', 'minimum' => $minimum];
            }
            // Garde-fou contre une faute de frappe (500 € au lieu de 50 €).
            if ($montant > max($minimum * 10, $minimum + 50000)) {
                return ['ok' => false, 'erreur' => 'trop_haut', 'minimum' => $minimum];
            }

            $maj = ['prix_actuel' => $montant, 'meneur_id' => $user->id, 'nb_offres' => $e->nb_offres + 1];
            // « Dernière chance » : une offre dans les dernières secondes rallonge le chrono.
            $prolonge = ! $e->mort_subite && $e->fin_at->lt(now()->addSeconds(self::PROLONGATION));
            if ($prolonge) {
                $maj['fin_at'] = now()->addSeconds(self::PROLONGATION);
            }
            $e->forceFill($maj)->save();

            LiveOffre::create([
                'live_session_id' => $e->live_session_id,
                'listing_id' => $e->listing_id,
                'live_enchere_id' => $e->id,
                'user_id' => $user->id,
                'montant' => $montant,
                'type' => 'offre',
                'created_at' => now(),
            ]);
            LiveService::message($e->live, $user, 'a enchéri ' . self::euros($montant) . ($prolonge ? ' · ⏱ +' . self::PROLONGATION . ' s' : ''), 'offre', $e->listing_id);

            return ['ok' => true, 'erreur' => null, 'minimum' => $e->offreMinimale()];
        });
    }

    /**
     * Pré-enchère sur un article « enchère » pas encore lancé (une par membre,
     * la dernière remplace la précédente).
     *
     * @return array{ok:bool, erreur:?string}
     */
    public static function preEncherir(LiveSession $live, Listing $article, User $user, int $montant): array
    {
        if ($refus = self::refus($user, $live)) {
            return ['ok' => false, 'erreur' => $refus];
        }
        $mode = $live->articles()->whereKey($article->id)->first()?->pivot?->mode;
        if ($mode !== 'enchere' || $article->status !== 'published') {
            return ['ok' => false, 'erreur' => 'pas_enchere'];
        }
        if (LiveEnchere::where('live_session_id', $live->id)->where('listing_id', $article->id)->whereNotIn('statut', ['sans_offre', 'refusee', 'impayee'])->exists()) {
            return ['ok' => false, 'erreur' => 'deja_lancee'];
        }
        if ($montant < 100 || $montant > 1000000) {
            return ['ok' => false, 'erreur' => 'trop_bas'];
        }

        LiveOffre::where('live_session_id', $live->id)->where('listing_id', $article->id)->where('type', 'pre')
            ->whereNull('live_enchere_id')->where('user_id', $user->id)->delete();
        LiveOffre::create([
            'live_session_id' => $live->id,
            'listing_id' => $article->id,
            'user_id' => $user->id,
            'montant' => $montant,
            'type' => 'pre',
            'created_at' => now(),
        ]);

        return ['ok' => true, 'erreur' => null];
    }

    // --- Suivi (planificateur) -----------------------------------------------------

    /**
     * Enchères acceptées : payée → « payee » ; délai dépassé → l'impayé est
     * compté, et l'article est proposé UNE fois à la 2e meilleure offre.
     */
    public static function suivrePaiements(): int
    {
        $n = 0;
        foreach (LiveEnchere::where('statut', 'acceptee')->get() as $e) {
            $article = Listing::find($e->listing_id);
            if (! $article) {
                continue;
            }
            if ($article->status === 'sold') {
                $e->forceFill(['statut' => 'payee'])->save();
                $n++;

                continue;
            }
            if ($e->paiement_limite_at && $e->paiement_limite_at->isFuture()) {
                continue;
            }

            $deuxiemeChance = DB::transaction(function () use ($e, $article) {
                User::whereKey($e->gagnant_id)->increment('encheres_impayees');

                $suivant = $e->rang_gagnant < 2 ? LiveOffre::query()
                    ->where('live_enchere_id', $e->id)
                    ->where('user_id', '!=', $e->gagnant_id)
                    ->whereHas('user', fn ($q) => $q->where('encheres_impayees', '<', self::IMPAYES_MAX)
                        ->where(fn ($b) => $b->whereNull('is_banned')->orWhere('is_banned', false)))
                    ->orderByDesc('montant')->orderBy('id')->first() : null;

                if ($suivant) {
                    $e->forceFill(['rang_gagnant' => 2])->save();
                    self::reserverPourGagnant($e, (int) $suivant->user_id, (int) $suivant->montant);

                    return true;
                }

                $e->forceFill(['statut' => 'impayee'])->save();
                if ($e->prix_annonce_origine !== null) {
                    $article->forceFill(['price' => $e->prix_annonce_origine])->saveQuietly();
                }

                return false;
            });
            if ($deuxiemeChance) {
                self::conclure($e);
            }
            $n++;
        }

        return $n;
    }

    // --- Affichage -----------------------------------------------------------------

    /** Enchère en cours (ou en attente du vendeur) dans ce live. */
    public static function active(LiveSession $live): ?LiveEnchere
    {
        return LiveEnchere::where('live_session_id', $live->id)->whereIn('statut', ['en_cours', 'terminee'])->latest('id')->first();
    }

    /** Ce que voit chaque personne : enchère du moment, ou résultat récent. */
    public static function etat(LiveSession $live, ?User $user): ?array
    {
        $e = LiveEnchere::where('live_session_id', $live->id)->latest('id')->first();
        if (! $e) {
            return null;
        }
        $e = self::cloturerSiFini($e);
        // Une enchère finie s'efface de l'écran au bout d'un moment.
        if (in_array($e->statut, ['sans_offre', 'refusee', 'payee', 'impayee'], true) && $e->updated_at->lt(now()->subSeconds(20))) {
            return null;
        }
        if ($e->statut === 'acceptee' && $e->updated_at->lt(now()->subSeconds(45)) && (int) $e->gagnant_id !== (int) $user?->id && ! $live->estVendeur($user)) {
            return null;
        }

        $article = $e->article()->with('images')->first();
        $moi = $user?->id;

        return [
            'id' => $e->id,
            'statut' => $e->statut,
            'article' => $article ? [
                'id' => $article->id,
                'titre' => $article->title,
                'photo' => Vignette::url($article->images->sortBy('order')->first()?->url),
                'etat' => $article->etat ?: null,
            ] : null,
            'prix' => $e->prix_actuel,
            'prix_texte' => self::euros($e->prix_actuel),
            'minimum' => $e->offreMinimale(),
            'minimum_texte' => self::euros($e->offreMinimale()),
            'pas' => $e->pas,
            'nb_offres' => $e->nb_offres,
            'fin_dans_ms' => $e->statut === 'en_cours' ? max(0, (int) round(now()->diffInMilliseconds($e->fin_at, false))) : 0,
            'mort_subite' => $e->mort_subite,
            'meneur' => $e->meneur?->name,
            'moi_en_tete' => $moi && (int) $e->meneur_id === (int) $moi,
            'gagnant' => $e->gagnant?->name,
            'moi_gagnant' => $moi && (int) $e->gagnant_id === (int) $moi,
            'prix_gagnant_texte' => $e->prix_gagnant ? self::euros((int) $e->prix_gagnant) : null,
            'payer_url' => $moi && (int) $e->gagnant_id === (int) $moi && $e->statut === 'acceptee' && $article
                ? route('checkout.show', $article, absolute: false) : null,
            'paye' => (bool) ($moi && (int) $e->gagnant_id === (int) $moi && $e->statut === 'payee' && $e->transaction_id),
            'commande_url' => $moi && (int) $e->gagnant_id === (int) $moi && $e->transaction_id
                ? route('account.transactions.show', $e->transaction_id, absolute: false) : null,
            'carte' => $moi && (int) $e->gagnant_id === (int) $moi ? $user->encheres_carte_libelle : null,
            'debite_texte' => $moi && (int) $e->gagnant_id === (int) $moi && $e->transaction_id
                ? TableauDeBord::euros((float) Transaction::whereKey($e->transaction_id)->value('amount')) : null,
            'paiement_limite_ms' => $e->paiement_limite_at ? max(0, (int) round(now()->diffInMilliseconds($e->paiement_limite_at, false))) : null,
        ];
    }

    /** Pré-enchères sur l'article mis en avant (s'il est en mode enchère et pas encore lancé). */
    public static function preEtat(LiveSession $live, ?int $articleId, ?User $user): ?array
    {
        if (! $articleId) {
            return null;
        }
        $mode = DB::table('live_session_listing')->where('live_session_id', $live->id)->where('listing_id', $articleId)->value('mode');
        if ($mode !== 'enchere') {
            return null;
        }
        if (LiveEnchere::where('live_session_id', $live->id)->where('listing_id', $articleId)->whereNotIn('statut', ['sans_offre', 'refusee', 'impayee'])->exists()) {
            return null;
        }
        $pres = LiveOffre::where('live_session_id', $live->id)->where('listing_id', $articleId)->where('type', 'pre')->whereNull('live_enchere_id');

        return [
            'article_id' => $articleId,
            'nb' => (clone $pres)->count(),
            'max' => (int) (clone $pres)->max('montant'),
            'max_texte' => self::euros((int) (clone $pres)->max('montant')),
            'moi' => $user ? (int) (clone $pres)->where('user_id', $user->id)->value('montant') : 0,
        ];
    }
}
