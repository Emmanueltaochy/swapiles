<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\LiveSession;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StripePaymentIntentService;
use Illuminate\Support\Facades\DB;

/**
 * Paiement avec la carte enregistrée pendant un live : enchère gagnée
 * (débit automatique) ou achat en un geste au prix de l'annonce.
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
        if (! $vendeurPro && ParrainageService::protectionOfferte($acheteur)) {
            $pricing = $pricing->sansProtection();
        }

        return ['ok' => true, 'raison' => null, 'pricing' => $pricing, 'remise' => $remise, 'pro' => $vendeurPro];
    }

    /**
     * Débite la carte et enregistre la vente payée. Rien n'est débité si la
     * banque refuse ou demande une validation.
     *
     * @return array{transaction:?Transaction, raison:?string}
     */
    public static function debiter(LiveSession $live, Listing $article, User $acheteur, int $itemCents, string $origine, array $metadata = []): array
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
        ] + ($remise['champs'] ?? [
            'delivery_method' => 'hand_delivery',
            'hand_delivery_location' => $boutique ? $vendeurPro->pro_adresse : ($article->hand_delivery_location ?: $article->location_address),
        ]));

        $resultat = app(StripePaymentIntentService::class)->debiterHorsSession(
            $pricing->aPayerCents(),
            $acheteur->stripe_customer_id,
            $acheteur->encheres_carte_pm,
            $metadata + [
                'transaction_id' => $transaction->id,
                'listing_id' => $article->id,
                'seller_id' => $article->user_id,
                'buyer_id' => $acheteur->id,
                'delivery_method' => $transaction->delivery_method,
                'origine' => $origine,
            ],
            $acheteur->email,
        );

        if (! $resultat['ok']) {
            $transaction->update(['status' => 'cancelled']);

            return ['transaction' => null, 'raison' => mb_substr((string) $resultat['raison'], 0, 60)];
        }

        $transaction->update(['stripe_payment_intent_id' => $resultat['pi']]);
        TransactionPayment::marquerPaye(collect([$transaction->fresh()]));
        DB::table('live_reservations')->where('listing_id', $article->id)->where('expire_at', '>', now())->update(['expire_at' => now()]);

        try {
            AdminEvent::notify(
                'Nouvelle vente validée (' . ($origine === 'enchere' ? 'enchère live' : 'achat en live') . ')',
                'Vente de ' . TableauDeBord::euros((float) $transaction->amount) . ' : ' . $article->title,
                route('account.transactions.show', $transaction),
                'sale_completed'
            );
        } catch (\Throwable $ex) {
            report($ex);
        }

        return ['transaction' => $transaction->fresh(), 'raison' => null];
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

        return [
            'ok' => true,
            'titre' => $article->title,
            'lignes' => $lignes,
            'total_texte' => TableauDeBord::euros($pr->aPayerEuros()),
            'carte' => $acheteur->encheres_carte_libelle ?: 'ta carte',
            'remise' => LiveRemise::configuree($live)
                ? LiveRemise::libelleChoix($live, LiveRemise::choix($live, $acheteur))
                : '🤝 Main propre : ' . ($article->hand_delivery_location ?: $article->location_address ?: 'à convenir avec le vendeur'),
        ];
    }
}
