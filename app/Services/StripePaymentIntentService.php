<?php

namespace App\Services;

use App\Models\User;
use Stripe\StripeClient;

/**
 * Création du PaymentIntent, isolée pour être mockable en test (on capture le
 * montant exact envoyé à Stripe) et pour centraliser la configuration Stripe.
 *
 * Item 9 :
 *   - moyens de paiement restreints à carte + Link (pas de virement / redirects) ;
 *   - receipt_email renseigné (reçu Stripe automatique à l'acheteur) ;
 *   - Customer Stripe créé une fois puis réutilisé (rattachement des paiements).
 */
class StripePaymentIntentService
{
    private function client(): StripeClient
    {
        return new StripeClient(env('STRIPE_SECRET'));
    }

    /**
     * @param  int  $amountCents  Montant EXACT à débiter (centimes entiers) — doit
     *                            toujours être égal au « Total à payer » affiché.
     * @param  array<string,mixed>  $metadata
     * @param  array{receipt_email?:string|null, customer?:string|null}  $options
     * @return object  PaymentIntent Stripe (->id, ->client_secret)
     */
    public function create(int $amountCents, array $metadata, array $options = [], string $currency = 'eur'): object
    {
        $params = [
            'amount' => $amountCents,
            'currency' => $currency,
            // Restreint explicitement les moyens de paiement à carte + Link.
            'payment_method_types' => ['card', 'link'],
            'metadata' => $metadata,
        ];

        if (!empty($options['customer'])) {
            $params['customer'] = $options['customer'];
        }

        if (!empty($options['receipt_email'])) {
            $params['receipt_email'] = $options['receipt_email'];
        }

        return $this->client()->paymentIntents->create($params);
    }

    /**
     * Le paiement a-t-il VRAIMENT réussi chez Stripe, pour au moins ce montant ?
     * On ne croit jamais la page de retour ni un message non signé sur parole.
     */
    public function paiementReussi(string $paymentIntentId, int $montantCents): bool
    {
        if (blank(env('STRIPE_SECRET'))) {
            return false;
        }

        try {
            $pi = $this->client()->paymentIntents->retrieve($paymentIntentId);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        return ($pi->status ?? null) === 'succeeded'
            && (int) ($pi->amount_received ?? 0) >= $montantCents;
    }

    /** Empreinte de la carte utilisée (même carte = même personne), ou null. */
    public function carteEmpreinte(string $paymentIntentId): ?string
    {
        if (blank(env('STRIPE_SECRET'))) {
            return null;
        }

        $pi = $this->client()->paymentIntents->retrieve($paymentIntentId, ['expand' => ['payment_method']]);

        return $pi->payment_method->card->fingerprint ?? null;
    }

    /** Annule un paiement en attente (ignoré si Stripe n'est pas configuré). */
    public function annuler(string $paymentIntentId): void
    {
        if (blank(env('STRIPE_SECRET'))) {
            return;
        }

        try {
            $this->client()->paymentIntents->cancel($paymentIntentId);
        } catch (\Throwable $e) {
            // Déjà annulé, ou payé entre-temps : le webhook « payé » ne
            // trouvera plus la commande en attente ; on le signale à l'admin.
            report($e);
        }
    }

    /**
     * Renvoie l'id du Customer Stripe de l'acheteur, en le créant au besoin puis
     * en le mémorisant sur le user pour réutilisation. Renvoie null si Stripe
     * échoue (le paiement doit rester possible sans Customer).
     */
    public function resolveCustomerId(User $buyer): ?string
    {
        if (!empty($buyer->stripe_customer_id)) {
            return $buyer->stripe_customer_id;
        }

        try {
            $customer = $this->client()->customers->create([
                'email' => $buyer->email,
                'name' => $buyer->name,
                'metadata' => ['user_id' => (string) $buyer->id],
            ]);

            $buyer->forceFill(['stripe_customer_id' => $customer->id])->save();

            return $customer->id;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    // --- Enchères en live : carte enregistrée, puis débit du gagnant -------------

    /** Prépare l'enregistrement d'une carte (sans rien débiter). */
    public function creerSetupIntent(string $customerId): object
    {
        return $this->client()->setupIntents->create([
            'customer' => $customerId,
            'usage' => 'off_session',
            'payment_method_types' => ['card'],
            'metadata' => ['usage' => 'encheres_live'],
        ]);
    }

    /**
     * Carte enregistrée avec succès pour CE client ? Renvoie l'identifiant de
     * la carte et son libellé (« Visa ••4242 »), sinon null.
     *
     * @return array{pm:string, libelle:string}|null
     */
    public function carteEnregistree(string $setupIntentId, string $customerId): ?array
    {
        if (blank(env('STRIPE_SECRET'))) {
            return null;
        }

        try {
            $si = $this->client()->setupIntents->retrieve($setupIntentId, ['expand' => ['payment_method']]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if (($si->status ?? null) !== 'succeeded' || ($si->customer ?? null) !== $customerId || empty($si->payment_method)) {
            return null;
        }

        $carte = $si->payment_method->card ?? null;

        return [
            'pm' => $si->payment_method->id,
            'libelle' => trim(ucfirst((string) ($carte->brand ?? 'Carte')) . ' ••' . ($carte->last4 ?? '')),
        ];
    }

    /** Retire la carte enregistrée chez Stripe (ignoré si Stripe n'est pas configuré). */
    public function detacherCarte(string $paymentMethodId): void
    {
        if (blank(env('STRIPE_SECRET'))) {
            return;
        }

        try {
            $this->client()->paymentMethods->detach($paymentMethodId);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Débite le gagnant d'une enchère avec sa carte enregistrée, sans qu'il
     * soit sur la page. Si la banque demande une validation (3D Secure) ou
     * refuse, rien n'est débité : le gagnant paie alors lui-même.
     *
     * @return array{ok:bool, pi:?string, raison:?string}
     */
    public function debiterHorsSession(int $amountCents, string $customerId, string $paymentMethodId, array $metadata, ?string $email = null): array
    {
        if (blank(env('STRIPE_SECRET'))) {
            return ['ok' => false, 'pi' => null, 'raison' => 'stripe_absent'];
        }

        // Clé d'idempotence (panier du live) : un nouvel essai ne débite jamais deux fois.
        $cle = $metadata['_cle'] ?? null;
        unset($metadata['_cle']);

        try {
            $params = [
                'amount' => $amountCents,
                'currency' => 'eur',
                'customer' => $customerId,
                'payment_method' => $paymentMethodId,
                'payment_method_types' => ['card'],
                'off_session' => true,
                'confirm' => true,
                'metadata' => $metadata,
            ];
            if ($email) {
                $params['receipt_email'] = $email;
            }
            $pi = $this->client()->paymentIntents->create($params, $cle ? ['idempotency_key' => mb_substr($cle, 0, 255)] : []);
        } catch (\Stripe\Exception\CardException $e) {
            // Carte refusée ou validation bancaire demandée : on n'insiste pas.
            $piId = $e->getError()->payment_intent->id ?? null;
            if ($piId) {
                $this->annuler($piId);
            }

            return ['ok' => false, 'pi' => null, 'raison' => (string) ($e->getError()->code ?? 'carte_refusee')];
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'pi' => null, 'raison' => 'erreur'];
        }

        if (($pi->status ?? null) === 'succeeded' && (int) ($pi->amount_received ?? 0) >= $amountCents) {
            return ['ok' => true, 'pi' => $pi->id, 'raison' => null];
        }

        $this->annuler($pi->id);

        return ['ok' => false, 'pi' => null, 'raison' => (string) ($pi->status ?? 'inconnu')];
    }
}
