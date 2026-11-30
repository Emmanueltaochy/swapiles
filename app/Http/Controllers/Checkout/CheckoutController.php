<?php

namespace App\Http\Controllers\Checkout;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Transaction;
use App\Models\ListingOffer;
use App\Support\AdminEvent;
use App\Support\TransactionPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\ColissimoRateService;
use App\Services\StripePaymentIntentService;
use App\Support\OrderPricing;

class CheckoutController extends Controller
{
    public function start(Request $request, Listing $listing)
    {
        if (!Auth::check()) {
            // guest() mémorise l'URL courante (le tunnel) comme destination :
            // après connexion, l'acheteur revient directement ici.
            return redirect()->guest(route('login'))->with('status', 'Connectez-vous pour finaliser votre achat.');
        }

        // Article déjà vendu / indisponible : message clair plutôt qu'une erreur brute.
        $alreadySold = $listing->status === 'sold'
            || Transaction::where('listing_id', $listing->id)
                ->whereIn('status', ['paid', 'completed'])
                ->exists();

        if ($alreadySold) {
            return redirect()->route('listings.show', $listing)
                ->with('status', "Cet article vient d'être vendu. 😔");
        }

        // Article relié à une boutique Shopify : vendu entre-temps en magasin ?
        if (! \App\Support\Shopify\ShopifyStock::disponible($listing)) {
            return redirect()->route('listings.show', $listing)
                ->with('status', \App\Support\Shopify\ShopifyStock::MESSAGE);
        }

        // Vendeur en vacances : pas d'achat avant son retour.
        if ($listing->status === \App\Support\Vacances::STATUT) {
            return redirect()->route('listings.show', $listing)
                ->with('status', 'Le vendeur est en vacances : l’article sera de nouveau disponible à son retour.');
        }

        // Lot : un autre acheteur est en train de payer cet article.
        if (\App\Support\Lots::reservePourUnAutre($listing, Auth::user())) {
            return redirect()->route('listings.show', $listing)
                ->with('status', 'Cet article est en cours d’achat par quelqu’un d’autre. Revenez dans quelques minutes.');
        }

        // Vente en direct : un autre spectateur est en train de payer cet article.
        if (\App\Support\LiveService::reservePourUnAutre($listing, Auth::user())) {
            return redirect()->route('listings.show', $listing)
                ->with('status', 'Cet article est réservé quelques minutes par un acheteur du live. Revenez un peu plus tard.');
        }

        // Achat en ligne possible pour une vente classique ou à prix négociable.
        abort_unless(in_array($listing->listing_type, ['achat', 'negoce-prix'], true), 403);
        abort_if($listing->price <= 0, 403);

        // Le vendeur doit RÉELLEMENT pouvoir encaisser par carte (compte Stripe
        // opérationnel). Sinon on renvoie vers l'annonce (remise en main propre).
        if (! $listing->isOnlinePayable()) {
            return redirect()->route('listings.show', $listing)
                ->with('status', "Le paiement par carte n'est pas disponible pour cet article. Contactez le vendeur pour une remise en main propre.");
        }

        $offer = null;

        if ($request->filled('offer')) {
            // Une offre spéciale expirée (48 h) ne s'applique plus.
            $offer = ListingOffer::valide()->where('id', $request->input('offer'))
                ->where('listing_id', $listing->id)
                ->where('buyer_id', Auth::id())
                ->where('status', 'accepted')
                ->first();

            if (!$offer) {
                return redirect()->route('listings.show', $listing)
                    ->with('status', "Cette offre n'est plus disponible.");
            }
        }

        // Périmètre de points relais proposé pour cette annonce : surcharge
        // annonce > défaut vendeur > tous les relais actifs de l'île.
        $relayPoints = $listing->effectiveRelayPoints();

        if ($request->isMethod('GET')) {
            return view('checkout.order', [
                'listing' => $listing,
                'offer' => $offer,
                'itemAmount' => $offer ? (int) $offer->amount : (int) $listing->price,
                'relayPoints' => $relayPoints,
                // Parrainage : protection offerte au filleul, crédit du portefeuille.
                'protectionOfferte' => \App\Support\ParrainageService::protectionOfferte(Auth::user()),
                'creditDisponible' => \App\Support\Portefeuille::solde(Auth::user()),
                'vendeurPro' => \App\Support\ComptePro::annonceDePro($listing) ? $listing->user : null,
            ]);
        }

        $deliveryMethod = $request->input('delivery_method');

        // Vendeur professionnel : remise choisie par le pro.
        $vendeurPro = \App\Support\ComptePro::annonceDePro($listing) ? $listing->user : null;

        if ($deliveryMethod === 'livraison_pro') {
            // Le pro livre lui-même, à son prix (ou offerte).
            abort_unless($vendeurPro && \App\Support\ComptePro::livraison($vendeurPro), 403);

            $validated = $request->validate([
                'delivery_method' => ['required', 'in:livraison_pro'],
                'buyer_full_name' => ['required', 'string', 'max:120'],
                'buyer_phone' => ['required', 'string', 'max:40'],
                'shipping_address_line1' => ['required', 'string', 'max:255'],
                'shipping_address_line2' => ['nullable', 'string', 'max:255'],
                'shipping_postal_code' => ['required', 'string', 'max:20'],
                'shipping_city' => ['required', 'string', 'max:120'],
                'shipping_territory' => ['nullable', 'string', 'max:80'],
                'shipping_country' => ['nullable', 'string', 'max:80'],
            ], [
                'buyer_full_name.required' => 'Le nom complet est obligatoire pour la livraison.',
                'buyer_phone.required' => 'Le numéro de téléphone est obligatoire pour la livraison.',
                'shipping_address_line1.required' => 'L’adresse est obligatoire pour la livraison.',
                'shipping_postal_code.required' => 'Le code postal est obligatoire pour la livraison.',
                'shipping_city.required' => 'La ville est obligatoire pour la livraison.',
            ]);
        } elseif ($deliveryMethod === 'colissimo') {
            abort_unless(($listing->requires_online_payment ?? false) && ($listing->allows_colissimo ?? false), 403);

            $validated = $request->validate([
                'delivery_method' => ['required', 'in:colissimo,hand_delivery'],
                'colissimo_delivery_type' => ['nullable', 'in:home'],
                'buyer_full_name' => ['required', 'string', 'max:120'],
                'buyer_phone' => ['required', 'string', 'max:40'],
                'shipping_address_line1' => ['nullable', 'required_if:colissimo_delivery_type,home', 'string', 'max:255'],
                'shipping_address_line2' => ['nullable', 'string', 'max:255'],
                'shipping_postal_code' => ['required', 'string', 'max:20'],
                'shipping_city' => ['required', 'string', 'max:120'],
                'shipping_territory' => ['required', 'string', 'max:80'],
                'shipping_country' => ['nullable', 'string', 'max:80'],
            ], [
                // Messages précis : l'acheteur doit savoir EXACTEMENT quoi corriger.
                'buyer_full_name.required' => 'Le nom complet est obligatoire pour l’expédition.',
                'buyer_phone.required' => 'Le numéro de téléphone est obligatoire pour l’expédition (le transporteur en a besoin).',
                'shipping_address_line1.required_if' => 'L’adresse est obligatoire pour la livraison à domicile.',
                'shipping_postal_code.required' => 'Le code postal est obligatoire pour l’expédition.',
                'shipping_city.required' => 'La ville est obligatoire pour l’expédition.',
                'shipping_territory.required' => 'Le territoire de livraison est obligatoire.',
            ]);
        } elseif ($deliveryMethod === 'relay') {
            abort_unless((bool) config('features.relay_points'), 403);

            $validated = $request->validate([
                'delivery_method' => ['required', 'in:colissimo,hand_delivery,relay'],
                'relay_point_id' => ['required', 'integer'],
            ], [
                'relay_point_id.required' => 'Choisis un point relais pour retirer ton colis.',
            ]);

            // Le point relais choisi doit faire partie du périmètre proposé pour
            // cette annonce (surcharge annonce > défaut vendeur > île entière).
            $relayPoint = $relayPoints->firstWhere('id', (int) $validated['relay_point_id']);

            if (! $relayPoint) {
                return back()->withInput()->withErrors([
                    'relay_point_id' => "Ce point relais n'est pas disponible pour cette annonce.",
                ]);
            }
        } elseif ($deliveryMethod === 'hand_delivery') {
            // Chez un pro : retrait dans sa boutique (code à présenter).
            abort_unless(
                ($vendeurPro && \App\Support\ComptePro::retraitBoutique($vendeurPro))
                || ($listing->allows_hand_delivery ?? $listing->pickup_enabled ?? true),
                403
            );

            $validated = $request->validate([
                'delivery_method' => ['required', 'in:colissimo,hand_delivery,relay'],
            ]);
        } else {
            abort(422, 'Choisissez un mode de remise.');
        }

        /*
         |--------------------------------------------------------------------------
         | Montant article
         |--------------------------------------------------------------------------
         | Si une offre acceptée existe, le paiement CB doit utiliser le montant
         | de l'offre, pas l'ancien prix de l'annonce.
         */
        $itemAmount = $offer
            ? (float) $offer->amount
            : (float) $listing->price;

        /*
         |--------------------------------------------------------------------------
         | Livraison
         |--------------------------------------------------------------------------
         | 0 en remise en main propre. En Colissimo : tarif réel (aucun faux prix).
         */
        $shippingEuros = 0.0;

        if ($deliveryMethod === 'livraison_pro') {
            $shippingEuros = \App\Support\ComptePro::prixLivraison($vendeurPro);
        }

        if ($deliveryMethod === 'colissimo') {
            try {
                $shippingEuros = (float) app(ColissimoRateService::class)->calculateForListing($listing, $validated);
            } catch (\Throwable $e) {
                report($e);

                return back()
                    ->withInput()
                    ->withErrors([
                        'delivery_method' => "Le tarif Colissimo réel n'a pas pu être calculé pour le moment. Aucun faux prix n’a été appliqué.",
                    ]);
            }
        }

        /*
         |--------------------------------------------------------------------------
         | SOURCE DE VÉRITÉ UNIQUE DES MONTANTS (centimes)
         |--------------------------------------------------------------------------
         | protection = clamp(round(prix*10%, 2, HALF_UP), 0,50 €, 15,00 €)
         | commission vendeur = 0  -> le vendeur reçoit EXACTEMENT le prix affiché
         | total = prix + protection + livraison
         |
         | Ce même objet alimente l'affichage ET le montant du PaymentIntent :
         | le montant débité est TOUJOURS égal au « Total à payer » affiché.
         */
        /*
         |--------------------------------------------------------------------------
         | Frais de point relais
         |--------------------------------------------------------------------------
         | Surcoût fixe payé par l'acheteur, ajouté au total. Réparti en aval :
         | part commerçant (relay_merchant_fee) + part plateforme (le reste).
         | Le vendeur n'est jamais impacté (il touche le prix article).
         */
        $relayFeeEuros = 0.0;
        $relayMerchantFeeEuros = 0.0;

        if ($deliveryMethod === 'relay') {
            $relayFeeEuros = max(0.0, (float) config('pricing.relay_fee', 3.00));
            // La part commerçant ne peut pas dépasser le total des frais relais.
            $relayMerchantFeeEuros = min($relayFeeEuros, max(0.0, (float) config('pricing.relay_merchant_fee', 1.00)));
        }

        $buyer = Auth::user();
        // Achat réservé pendant un live (paiement de secours) : prix annoncé = prix payé.
        $depuisLive = \App\Support\OrigineVente::pour($listing, $buyer)['origine'] !== 'normale';
        $calculer = fn () => match (true) {
            $depuisLive => OrderPricing::liveFromEuros($itemAmount, $shippingEuros, $relayFeeEuros, $deliveryMethod === 'livraison_pro'),
            (bool) $vendeurPro => OrderPricing::proFromEuros($itemAmount, $shippingEuros, $relayFeeEuros, \App\Support\ComptePro::taux($vendeurPro), $deliveryMethod === 'livraison_pro'),
            default => OrderPricing::fromEuros($itemAmount, $shippingEuros, $relayFeeEuros),
        };
        $pricing = $calculer();

        // Parrainage : 1er achat d'un filleul → protection acheteur offerte.
        if (! $depuisLive && \App\Support\ParrainageService::protectionOfferte($buyer)) {
            $pricing = $pricing->sansProtection();
        }

        // Crédit du portefeuille (coché par défaut). Un crédit réservé par un
        // paiement abandonné depuis plus de 15 min est d'abord libéré.
        $piService = app(StripePaymentIntentService::class);
        if ($request->boolean('utiliser_credit', true)) {
            Transaction::where('buyer_id', $buyer->id)->where('status', 'pending')->where('credit_utilise', '>', 0)
                ->where('created_at', '<', now()->subMinutes(15))->get()
                ->each(function (Transaction $ancienne) use ($piService) {
                    if ($ancienne->stripe_payment_intent_id) {
                        $piService->annuler($ancienne->stripe_payment_intent_id);
                    }
                    $ancienne->update(['status' => 'cancelled']); // rend le crédit
                });

            $solde = \App\Support\Portefeuille::solde($buyer);
            if ($solde > 0) {
                $pricing = $pricing->avecCredit($solde);
            }
        }

        $transaction = Transaction::create([
            'listing_id' => $listing->id,
            'listing_offer_id' => $offer?->id,
            'seller_id' => $listing->user_id,
            'buyer_id' => Auth::id(),
            // Montant débité sur la carte (total − crédit éventuel).
            'amount' => $pricing->aPayerEuros(),
            // Commission Swap'Îles : 0 entre particuliers, retenue sur la part d'un pro.
            'commission' => $pricing->commissionEuros(),
            'platform_commission' => $pricing->commissionEuros(),
            'vendeur_pro' => $vendeurPro !== null,
            'code_retrait' => $vendeurPro && $deliveryMethod === 'hand_delivery' ? \App\Support\ComptePro::codeRetrait() : null,
            'buyer_protection_fee' => $pricing->protectionEuros(),
            'protection_offerte' => $pricing->protectionOfferteEuros(),
            'credit_utilise' => $pricing->creditEuros(),
            'shipping_fee' => $pricing->shippingEuros(),
            'seller_amount' => $pricing->sellerEuros(),
            'currency' => 'EUR',
            'payment_method' => 'cb',
            'delivery_method' => $deliveryMethod,
            'buyer_full_name' => $validated['buyer_full_name'] ?? null,
            'buyer_phone' => $validated['buyer_phone'] ?? null,
            'shipping_address_line1' => $validated['shipping_address_line1'] ?? null,
            'shipping_address_line2' => $validated['shipping_address_line2'] ?? null,
            'shipping_postal_code' => $validated['shipping_postal_code'] ?? null,
            'shipping_city' => $validated['shipping_city'] ?? null,
            'shipping_country' => $validated['shipping_country'] ?? null,
            'hand_delivery_location' => $deliveryMethod === 'hand_delivery'
                ? (($vendeurPro && \App\Support\ComptePro::retraitBoutique($vendeurPro)) ? $vendeurPro->pro_adresse : ($listing->hand_delivery_location ?: $listing->location_address))
                : null,
            'relay_point_id' => $deliveryMethod === 'relay' ? $relayPoint->id : null,
            'relay_fee' => $pricing->relayFeeEuros(),
            'relay_merchant_fee' => $relayMerchantFeeEuros,
            'relay_status' => $deliveryMethod === 'relay' ? 'awaiting_deposit' : null,
            'relay_pickup_code' => $deliveryMethod === 'relay' ? $this->generatePickupCode() : null,
            'shipping_status' => 'pending',
            'status' => 'pending',
        ] + \App\Support\OrigineVente::pour($listing, $buyer));

        $metadata = [
            'transaction_id' => $transaction->id,
            'listing_id' => $listing->id,
            'listing_offer_id' => $offer?->id,
            'seller_id' => $listing->user_id,
            'buyer_id' => Auth::id(),
            'delivery_method' => $deliveryMethod,
        ];

        // On n'écrit colissimo_delivery_type QUE pour une expédition (sinon
        // métadonnées contradictoires « main propre » + « à expédier »).
        if ($deliveryMethod === 'colissimo') {
            $metadata['colissimo_delivery_type'] = $validated['colissimo_delivery_type'] ?? 'home';
        }

        if ($deliveryMethod === 'relay') {
            $metadata['relay_point_id'] = $relayPoint->id;
        }

        // Crédit : réservé maintenant (rendu si la commande est annulée).
        if ($pricing->creditCents() > 0) {
            $utilise = \App\Support\Portefeuille::utiliser($buyer, $pricing->creditCents(), $transaction);
            if ($utilise !== $pricing->creditCents()) {
                // Le solde a bougé entre-temps : on recalcule avec ce qui a été pris.
                $pricing = $calculer();
                if ($transaction->protection_offerte > 0) {
                    $pricing = $pricing->sansProtection();
                }
                $pricing = $pricing->avecCredit($utilise);
                $transaction->update(['amount' => $pricing->aPayerEuros(), 'credit_utilise' => $pricing->creditEuros()]);
            }
        }

        // Montant Stripe = montant exact à payer en centimes entiers (== affiché).
        // Item 9 : Customer réutilisé + reçu e-mail à l'acheteur, carte + Link.
        $paymentIntent = $piService->create(
            $pricing->aPayerCents(),
            $metadata,
            [
                'customer' => $piService->resolveCustomerId($buyer),
                'receipt_email' => $buyer->email,
            ],
        );

        $transaction->update([
            'stripe_payment_intent_id' => $paymentIntent->id,
        ]);

        // Point 12 : tracer chaque création de PaymentIntent avec son contexte,
        // pour reconstituer où les acheteurs abandonnent (tag [checkout-pi]).
        \Illuminate\Support\Facades\Log::info('[checkout-pi] created', [
            'transaction_id' => $transaction->id,
            'payment_intent' => $paymentIntent->id,
            'listing_id' => $listing->id,
            'listing_title' => $listing->title,
            'item_eur' => $pricing->itemEuros(),
            'protection_eur' => $pricing->protectionEuros(),
            'shipping_eur' => $pricing->shippingEuros(),
            'total_eur' => $pricing->totalEuros(),
            'credit_eur' => $pricing->creditEuros(),
            'a_payer_eur' => $pricing->aPayerEuros(),
            'delivery_method' => $deliveryMethod,
            'buyer_id' => $buyer->id,
        ]);

        return view('checkout.payment', [
            'listing' => $listing,
            'transaction' => $transaction,
            'clientSecret' => $paymentIntent->client_secret,
            'itemAmount' => $pricing->itemEuros(),
            'buyerProtectionFee' => $pricing->protectionEuros(),
            'shippingFee' => $pricing->shippingEuros(),
            'relayFee' => $pricing->relayFeeEuros(),
            'totalAmount' => $pricing->aPayerEuros(),
            'sellerAmount' => $pricing->sellerEuros(),
            'deliveryMethod' => $deliveryMethod,
            'protectionOfferte' => $pricing->protectionOfferteEuros(),
            'creditUtilise' => $pricing->creditEuros(),
            'vendeurPro' => $vendeurPro,
        ]);
    }

    /**
     * Code de retrait à présenter au commerçant (lisible, sans caractères
     * ambigus : ni O/0, ni I/1). Il n'a pas besoin d'être secret côté crypto :
     * il ne fait qu'apparier acheteur ↔ colis au comptoir.
     */
    private function generatePickupCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    public function success(Transaction $transaction)
    {
        abort_unless(
            auth()->id() === $transaction->buyer_id || auth()->id() === $transaction->seller_id,
            403
        );

        try {
            // Transition « payé » unique et idempotente : si le webhook Stripe
            // a déjà traité ce paiement, markPaidOnce renvoie false et ne
            // recrée NI notification NI e-mail (fin du doublon de notification).
            // On vérifie auprès de Stripe que le paiement a bien réussi : la
            // simple ouverture de cette page ne prouve rien.
            $justClaimed = TransactionPayment::confirmerAupresDeStripe($transaction);

            if ($justClaimed) {
                $freshTransaction = $transaction->fresh(['listing', 'seller', 'buyer']);

                AdminEvent::notify(
                    'Nouvelle vente validée',
                    'Vente de ' . number_format((float) $freshTransaction->amount, 2, ',', ' ') . ' € : ' . ($freshTransaction->listing->title ?? 'Annonce') . ' | vendeur : ' . ($freshTransaction->seller->name ?? '-') . ' | acheteur : ' . ($freshTransaction->buyer->name ?? '-'),
                    route('account.transactions.show', $freshTransaction),
                    'sale_completed'
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $paye = in_array($transaction->fresh()->status, ['paid', 'completed'], true);
        $redirect = redirect()
            ->route('account.transactions.show', $transaction)
            ->with('status', $paye
                ? 'Paiement confirmé. Votre achat est bien enregistré.'
                : 'Paiement en cours de confirmation par la banque. Vous serez prévenu dès qu’il est validé.');

        // Événement de conversion Pixel/GA : côté ACHETEUR, une seule fois par
        // session, indépendamment de qui (page succès ou webhook) a marqué payé.
        // Sinon la conversion serait perdue quand le webhook gagne la course.
        $pixelKey = 'pixel_purchase_' . $transaction->id;
        if (auth()->id() === $transaction->buyer_id
            && $transaction->fresh()->status === 'paid'
            && !session()->get($pixelKey, false)) {
            session()->put($pixelKey, true);
            $redirect->with('pixel_event', [
                'event' => 'Purchase',
                'params' => [
                    'value' => round((float) $transaction->amount, 2),
                    'currency' => 'EUR',
                    'content_name' => $transaction->listing->title ?? 'Article',
                    'content_ids' => [$transaction->listing_id],
                    'content_type' => 'product',
                ],
            ]);
            // GA4 : événement e-commerce standard « purchase » (point 11),
            // avec transaction_id pour la déduplication et la valeur.
            $redirect->with('ga_event', [
                'event' => 'purchase',
                'params' => [
                    'transaction_id' => (string) $transaction->id,
                    'value' => round((float) $transaction->amount, 2),
                    'currency' => 'EUR',
                    'items' => [[
                        'item_id' => (string) $transaction->listing_id,
                        'item_name' => $transaction->listing->title ?? 'Article',
                        'price' => round((float) $transaction->amount, 2),
                    ]],
                ],
            ]);
        }

        return $redirect;
    }

    public function cancel(Transaction $transaction)
    {
        abort_unless(auth()->id() === $transaction->buyer_id, 403);

        if (!$transaction->listing) {
            return redirect()->route('home')
                ->with('status', 'Paiement annulé.');
        }

        return redirect()
            ->route('listings.show', $transaction->listing)
            ->with('status', 'Paiement annulé. Vous pouvez réessayer à tout moment.');
    }
}
