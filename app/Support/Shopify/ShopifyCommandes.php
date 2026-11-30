<?php

namespace App\Support\Shopify;

use App\Jobs\AnnulerCommandeShopify;
use App\Jobs\EnvoyerCommandeShopify;
use App\Models\ShopifyBoutique;
use App\Models\Transaction;
use App\Services\ShopifyClient;
use App\Services\ShopifyException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Ventes Swap'Îles -> commandes Shopify.
 *
 * Choix : UNE commande Shopify par vente (transaction), y compris dans un lot
 * ou un panier de live. Un lot peut être remboursé article par article
 * (l'admin rembourse une vente) : une commande par vente permet d'annuler
 * exactement celle-là dans Shopify, sans toucher aux autres articles.
 * La livraison est portée par la vente qui la facture (shipping_fee > 0).
 *
 * Anti-doublon : identifiant stocké sur la vente + verrou + recherche, avant
 * création, d'une commande portant l'étiquette unique « swapiles-{id} ».
 */
class ShopifyCommandes
{
    /** Appelé par TransactionPayment::markPaidOnce, juste après le passage à « payé ». */
    public static function apresPaiement(Transaction $t): void
    {
        try {
            if (! self::concernee($t)) {
                return;
            }
            // Après le COMMIT : le job relit une vente réellement payée.
            EnvoyerCommandeShopify::dispatch($t->id)->afterCommit();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Hook du modèle Transaction (statut modifié) et du webhook Stripe (mise à jour groupée). */
    public static function surChangementStatut(Transaction $t): void
    {
        try {
            if (in_array($t->status, ['refunded', 'cancelled'], true)
                && filled($t->shopify_order_id) && $t->shopify_statut === 'envoyee') {
                AnnulerCommandeShopify::dispatch($t->id)->afterCommit();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** La vente porte sur une variante Shopify d'un vendeur dont la boutique est connectée. */
    public static function concernee(Transaction $t): bool
    {
        $t->loadMissing(['listing' => fn ($q) => $q->withTrashed(), 'seller']);

        return filled($t->listing?->shopify_variant_id) && ShopifyBoutique::pour($t->seller) !== null;
    }

    /**
     * Crée la commande dans Shopify (idempotent).
     *
     * @throws ShopifyException  pour que la file d'attente réessaie
     */
    public static function envoyer(int $transactionId): void
    {
        $verrou = Cache::lock('shopify:commande:' . $transactionId, 120);
        if (! $verrou->get()) {
            return; // un autre envoi est en cours pour cette vente.
        }

        try {
            $t = Transaction::find($transactionId);
            if (! $t || filled($t->shopify_order_id) || ! in_array($t->status, ['paid', 'completed'], true) || ! self::concernee($t)) {
                return;
            }
            $b = ShopifyBoutique::pour($t->seller);
            $client = app(ShopifyClient::class);
            $etiquette = self::etiquette($t);

            $orderId = $client->commandeParEtiquette($b, $etiquette)
                ?? $client->creerCommande($b, self::commande($t));

            $t->forceFill(['shopify_order_id' => $orderId, 'shopify_statut' => 'envoyee', 'shopify_erreur' => null])->saveQuietly();
            Log::info('Shopify : commande créée', ['transaction_id' => $t->id]);
        } catch (ShopifyException $e) {
            Transaction::whereKey($transactionId)->whereNull('shopify_order_id')
                ->update(['shopify_statut' => 'erreur', 'shopify_erreur' => $e->codeCourt]);
            Log::warning('Shopify : commande non créée', ['transaction_id' => $transactionId, 'erreur' => $e->codeCourt]);

            throw $e;
        } finally {
            $verrou->release();
        }

        // Il reste du stock ? L'article suivant est remis en vente tout de suite.
        if ($t->listing) {
            ShopifyCatalogue::relister($t->listing);
        }
    }

    public static function annuler(int $transactionId): void
    {
        $t = Transaction::find($transactionId);
        if (! $t || blank($t->shopify_order_id) || $t->shopify_statut !== 'envoyee'
            || ! in_array($t->status, ['refunded', 'cancelled'], true)) {
            return;
        }
        $t->loadMissing('seller');
        $b = ShopifyBoutique::pour($t->seller);
        if (! $b) {
            return;
        }

        try {
            app(ShopifyClient::class)->annulerCommande($b, $t->shopify_order_id,
                'Vente Swap\'Îles n°' . $t->id . ' ' . ($t->status === 'refunded' ? 'remboursée' : 'annulée') . ' : article remis en stock.');
            $t->forceFill(['shopify_statut' => 'annulee', 'shopify_erreur' => null])->saveQuietly();
            Log::info('Shopify : commande annulée', ['transaction_id' => $t->id]);
        } catch (ShopifyException $e) {
            $t->forceFill(['shopify_erreur' => 'annulation:' . $e->codeCourt])->saveQuietly();
            Log::warning('Shopify : annulation impossible', ['transaction_id' => $t->id, 'erreur' => $e->codeCourt]);

            throw $e;
        }
    }

    public static function etiquette(Transaction $t): string
    {
        return 'swapiles-' . $t->id;
    }

    /** Prix de l'article payé (hors protection, livraison, point relais ; crédit compris). */
    public static function prixArticle(Transaction $t): float
    {
        return round(max(0.0, (float) $t->amount + (float) $t->credit_utilise - (float) $t->buyer_protection_fee
            - (float) $t->shipping_fee - (float) $t->relay_fee), 2);
    }

    /** Données de la commande (OrderCreateOrderInput). E-mail de l'acheteur volontairement absent. */
    public static function commande(Transaction $t): array
    {
        $t->loadMissing(['listing' => fn ($q) => $q->withTrashed()]);
        $eur = fn (float $v) => ['shopMoney' => ['amount' => number_format($v, 2, '.', ''), 'currencyCode' => 'EUR']];
        $prix = self::prixArticle($t);
        $livraison = $t->delivery_method === 'livraison_pro' ? round((float) $t->shipping_fee, 2) : 0.0;
        $live = in_array($t->origine, ['live', 'enchere'], true) || $t->live_session_id !== null;

        $commande = [
            'currency' => 'EUR',
            'lineItems' => [[
                'variantId' => $t->listing->shopify_variant_id,
                'quantity' => 1,
                'priceSet' => $eur($prix),
            ]],
            'financialStatus' => 'PAID',
            'transactions' => [[
                'kind' => 'SALE',
                'status' => 'SUCCESS',
                'gateway' => "Swap'Îles",
                'amountSet' => $eur($prix + $livraison),
            ]],
            'tags' => array_values(array_filter(["Swap'Îles", $live ? 'Live' : null, self::etiquette($t)])),
            'note' => "Vente Swap'Îles n°" . $t->id,
        ];

        if ($livraison > 0) {
            $commande['shippingLines'] = [[
                'title' => 'Livraison ' . ($t->seller?->pro_raison_sociale ?: 'boutique') . " (Swap'Îles)",
                'priceSet' => $eur($livraison),
            ]];
        }

        if (filled($t->shipping_address_line1)) {
            [$prenom, $nom] = self::prenomNom((string) $t->buyer_full_name);
            $commande['shippingAddress'] = array_filter([
                'firstName' => $prenom,
                'lastName' => $nom,
                'address1' => $t->shipping_address_line1,
                'address2' => $t->shipping_address_line2,
                'zip' => $t->shipping_postal_code,
                'city' => $t->shipping_city,
                'countryCode' => self::codePays($t->shipping_postal_code, $t->shipping_country),
                'phone' => $t->buyer_phone,
            ], fn ($v) => filled($v));
        }

        return $commande;
    }

    /** « Marie-Claire Payet » -> [« Marie-Claire », « Payet »]. */
    private static function prenomNom(string $complet): array
    {
        $morceaux = preg_split('/\s+/', trim($complet)) ?: [];
        if (count($morceaux) <= 1) {
            return [null, $morceaux[0] ?? 'Client Swap\'Îles'];
        }
        $nom = array_pop($morceaux);

        return [implode(' ', $morceaux), $nom];
    }

    /** Les DROM ont leur propre code pays chez Shopify (RE, GP, MQ, GF, YT). */
    public static function codePays(?string $codePostal, ?string $pays): string
    {
        $cp = preg_replace('/\D/', '', (string) $codePostal);
        $parCp = match (substr($cp, 0, 3)) {
            '974' => 'RE', '971' => 'GP', '972' => 'MQ', '973' => 'GF', '976' => 'YT', default => null,
        };
        if ($parCp) {
            return $parCp;
        }

        $p = mb_strtolower(trim((string) $pays));

        return match (true) {
            str_contains($p, 'réunion') || str_contains($p, 'reunion') => 'RE',
            str_contains($p, 'guadeloupe') => 'GP',
            str_contains($p, 'martinique') => 'MQ',
            str_contains($p, 'guyane') => 'GF',
            str_contains($p, 'mayotte') => 'YT',
            default => 'FR',
        };
    }
}
