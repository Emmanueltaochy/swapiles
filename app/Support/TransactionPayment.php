<?php

namespace App\Support;

use App\Jobs\SendTransactionStatusEmails;
use App\Models\Notification;
use App\Models\Transaction;

/**
 * Transition « payé » d'une transaction, UNIQUE et idempotente.
 *
 * Deux chemins peuvent constater le paiement quasi simultanément :
 *   - la page de succès (retour navigateur après confirmPayment) ;
 *   - le webhook Stripe (payment_intent.succeeded / checkout.session.completed).
 *
 * Sans garde, les deux créaient chacun la notification de vente (doublon) et
 * seul le chemin « page de succès » envoyait l'e-mail vendeur (donc pas d'e-mail
 * quand le webhook gagnait la course). On centralise : une transition ATOMIQUE
 * pending -> paid, et seul l'appelant qui l'a réellement effectuée notifie et
 * déclenche les e-mails. L'autre appel est un no-op.
 */
class TransactionPayment
{
    /**
     * Passe la transaction à « payé » SEULEMENT si Stripe confirme que le
     * paiement a réussi, pour le bon montant. Sans cette vérification, il
     * suffisait d'ouvrir la page de retour (ou d'envoyer un faux message au
     * webhook) pour « payer » sans débourser un centime.
     */
    public static function confirmerAupresDeStripe(Transaction $transaction): bool
    {
        $transaction->refresh();
        if ($transaction->status !== 'pending' || blank($transaction->stripe_payment_intent_id)) {
            return false;
        }

        // Un lot : un seul paiement pour toutes ses ventes.
        $ventes = $transaction->transactionsDuLot();
        $attendu = (int) round($ventes->sum(fn ($t) => (float) $t->amount) * 100);
        $stripe = app(\App\Services\StripePaymentIntentService::class);

        if (! $stripe->paiementReussi($transaction->stripe_payment_intent_id, $attendu)) {
            return false;
        }

        return self::marquerPaye($ventes);
    }

    /**
     * Passe à « payé » une vente seule ou toutes les ventes d'un lot. Les
     * notifications et e-mails ne partent qu'une fois, pour la vente
     * principale (« Vous avez vendu un lot de 3 articles »).
     *
     * @param  \Illuminate\Support\Collection<int, Transaction>  $ventes
     */
    public static function marquerPaye(\Illuminate\Support\Collection $ventes): bool
    {
        $principale = $ventes->sortBy('id')->first();
        $fait = false;

        foreach ($ventes->sortBy('id') as $vente) {
            $fait = self::markPaidOnce($vente, $vente->id === $principale->id) || $fait;
        }

        return $fait;
    }

    /**
     * @return bool  true seulement si CET appel a fait passer la transaction à
     *               « paid » (et a donc créé les notifications + e-mails).
     */
    public static function markPaidOnce(Transaction $transaction, bool $notifier = true): bool
    {
        // Verrou par mise à jour conditionnelle : une seule requête peut faire
        // passer la ligne de pending à paid ; les suivantes affectent 0 ligne.
        $claimed = Transaction::whereKey($transaction->getKey())
            ->where('status', 'pending')
            ->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

        if ($claimed === 0) {
            return false; // déjà traité par l'autre chemin.
        }

        $fresh = $transaction->fresh(['listing', 'seller', 'buyer']);

        if ($fresh->listing && $fresh->listing->status !== 'sold') {
            $fresh->listing->update(['status' => 'sold']);
        }

        // L'article vendu quitte tous les lots en préparation.
        \App\Models\PanierArticle::where('listing_id', $fresh->listing_id)->delete();

        // Parrainage (mise à jour directe en base : pas d'événement du modèle).
        \App\Support\ParrainageService::surStatut($fresh);

        // Boutique Shopify connectée : commande créée là-bas (après le commit), stock décompté.
        \App\Support\Shopify\ShopifyCommandes::apresPaiement($fresh);

        // Article d'un lot (hors principal) : la notification du lot suffit.
        if (! $notifier) {
            $fresh->forceFill(['seller_paid_email_sent_at' => now()])->saveQuietly();

            return true;
        }

        self::createOnSiteNotifications($fresh);

        // E-mails fiables (Mail::raw) à l'acheteur ET au vendeur — même
        // mécanisme que les autres étapes (« expédié », « reçu »…), qui, lui,
        // fonctionne bien en prod.
        try {
            SendTransactionStatusEmails::dispatch($fresh->id, 'paid');
        } catch (\Throwable $e) {
            report($e);
        }

        return true;
    }

    /** Montant net revenant au vendeur (prix affiché, commission 0 %). */
    private static function sellerNet(Transaction $t): float
    {
        if ($t->lot_id) {
            return (float) $t->transactionsDuLot()->sum(fn ($v) => (float) $v->seller_amount);
        }

        if ((float) $t->seller_amount > 0) {
            return (float) $t->seller_amount;
        }

        return max(0, (float) $t->amount - (float) $t->commission
            - (float) $t->buyer_protection_fee - (float) $t->shipping_fee);
    }

    private static function createOnSiteNotifications(Transaction $t): void
    {
        if ($t->seller) {
            // Point 19 — si le vendeur n'a pas encore de compte opérationnel
            // (KYC différé), on transforme la notification de vente en
            // sollicitation « ton argent t'attend, ajoute ton IBAN ». La
            // demande de KYC part ainsi dès la vente, pendant tout le délai de
            // livraison, et non au dernier moment avant remboursement.
            $sellerNotPayoutReady = ! $t->seller->stripe_payouts_enabled;

            if ($sellerNotPayoutReady) {
                $net = number_format(self::sellerNet($t), 2, ',', ' ');
                Notification::create([
                    'user_id' => $t->seller_id,
                    'type' => 'transaction_paid_seller',
                    'title' => 'Vente confirmée 🎉 — ajoute ton IBAN',
                    'message' => 'Ta vente « ' . $t->libelleArticle() . ' » est payée. ' . $net
                        . ' € t’attendent : ajoute ton IBAN (2 min, sans pièce d’identité) pour les recevoir.',
                    'url' => route('account.wallet.index', absolute: false),
                ]);
            } else {
                Notification::create([
                    'user_id' => $t->seller_id,
                    'type' => 'transaction_paid_seller',
                    'title' => 'Nouvelle vente 🎉',
                    'message' => $t->lot_id
                        ? 'Votre ' . $t->libelleArticle() . ' a été acheté.'
                        : 'Votre article "' . ($t->listing->title ?? 'Annonce') . '" a été acheté.',
                    'url' => route('account.transactions.show', $t, absolute: false),
                ]);
            }
        }

        if ($t->buyer) {
            Notification::create([
                'user_id' => $t->buyer_id,
                'type' => 'transaction_paid_buyer',
                'title' => 'Achat confirmé ✅',
                'message' => 'Votre paiement a été validé pour "' . ($t->lot_id ? $t->libelleArticle() : ($t->listing->title ?? 'Annonce')) . '".',
                'url' => route('account.transactions.show', $t, absolute: false),
            ]);
        }
    }
}
