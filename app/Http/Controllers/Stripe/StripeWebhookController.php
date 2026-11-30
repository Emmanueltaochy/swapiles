<?php

namespace App\Http\Controllers\Stripe;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Webhook;
use App\Support\AdminEvent;
use App\Support\TransactionPayment;

class StripeWebhookController extends Controller
{
    public function handle(Request $request)
    {
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');
        $secret = env('STRIPE_WEBHOOK_SECRET');

        try {
            if ($secret) {
                $event = Webhook::constructEvent($payload, $signature, $secret);
            } else {
                $event = json_decode($payload);
            }
        } catch (\Throwable $e) {
            Log::warning('Stripe webhook invalide', [
                'error' => $e->getMessage(),
            ]);

            return response('Invalid signature', 400);
        }

        // Sans clé de signature, n'importe qui peut envoyer un faux message :
        // on n'accepte alors que « paiement réussi », revérifié auprès de Stripe.
        if (! $secret && ($event->type ?? null) !== 'payment_intent.succeeded') {
            Log::warning('Stripe webhook non signé ignoré', ['type' => $event->type ?? null]);

            return response('ok', 200);
        }

        switch ($event->type) {

            case 'payment_intent.succeeded':

                $paymentIntent = $event->data->object;

                // Un lot partage le même paiement : toutes ses ventes passent payées.
                $ventes = Transaction::where('stripe_payment_intent_id', $paymentIntent->id)->orderBy('id')->get();
                $transaction = $ventes->first();

                // Transition unique et idempotente (partagée avec la page de
                // succès) : crée notifications + e-mails une seule fois.
                // Message signé : Stripe l'a envoyé. Sinon, on revérifie le
                // paiement directement auprès de Stripe avant d'y croire.
                $claimed = $transaction && ($secret
                    ? TransactionPayment::marquerPaye($ventes)
                    : TransactionPayment::confirmerAupresDeStripe($transaction));

                if ($claimed) {
                    $fresh = $transaction->fresh(['listing']);

                    AdminEvent::notify(
                        'Paiement Stripe validé',
                        'Stripe a confirmé le paiement de ' . number_format((float) $fresh->amount, 2, ',', ' ') . ' € pour : ' . ($fresh->listing->title ?? 'Annonce'),
                        route('account.transactions.show', $fresh),
                        'stripe_payment'
                    );
                }

                break;

            case 'checkout.session.completed':

                $session = $event->data->object;

                $transactionId =
                    $session->metadata->transaction_id ?? null;

                if ($transactionId) {

                    $transaction = Transaction::find($transactionId);

                    if ($transaction && $transaction->status === 'pending') {
                        // On rattache le PaymentIntent avant la transition.
                        if (!empty($session->payment_intent) && empty($transaction->stripe_payment_intent_id)) {
                            $transaction->update([
                                'stripe_payment_intent_id' => $session->payment_intent,
                            ]);
                        }

                        TransactionPayment::markPaidOnce($transaction);
                    }
                }

                break;

            case 'payment_intent.payment_failed':

                $paymentIntent = $event->data->object;

                $concernees = Transaction::where('stripe_payment_intent_id', $paymentIntent->id)->pluck('id');

                Transaction::where(
                    'stripe_payment_intent_id',
                    $paymentIntent->id
                )->update([
                    'status' => 'cancelled',
                ]);

                // Parrainage : le crédit éventuellement utilisé est rendu.
                Transaction::whereIn('id', $concernees)->get()->each(fn ($t) => \App\Support\ParrainageService::surStatut($t));

                break;

            case 'charge.refunded':

                $charge = $event->data->object;

                // Lot remboursé en partie (un article) : l'admin a déjà mis à jour
                // la vente concernée, on ne touche pas aux autres articles.
                $lotPartiel = ! empty($charge->payment_intent)
                    && ! ($charge->refunded ?? false)
                    && Transaction::where('stripe_payment_intent_id', $charge->payment_intent)->whereNotNull('lot_id')->exists();

                if (!empty($charge->payment_intent) && ! $lotPartiel) {

                    $concernees = Transaction::where('stripe_payment_intent_id', $charge->payment_intent)->pluck('id');

                    Transaction::where(
                        'stripe_payment_intent_id',
                        $charge->payment_intent
                    )->update([
                        'status' => 'refunded',
                    ]);

                    // Parrainage : crédit rendu, pas de récompense. Shopify : commande annulée.
                    Transaction::whereIn('id', $concernees)->get()->each(function ($t) {
                        \App\Support\ParrainageService::surStatut($t);
                        \App\Support\Shopify\ShopifyCommandes::surChangementStatut($t);
                    });
                }

                break;
        }

        return response('Webhook reçu', 200);
    }
}
