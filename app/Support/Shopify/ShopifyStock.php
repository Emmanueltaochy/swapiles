<?php

namespace App\Support\Shopify;

use App\Models\Listing;
use App\Models\ShopifyBoutique;
use App\Services\ShopifyClient;
use App\Services\ShopifyException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Vérification du stock Shopify au moment d'acheter (live, enchère, paiement).
 *
 * Indispensable en live : la boutique physique vend aussi. Si Shopify dit 0,
 * l'achat est refusé et l'annonce masquée. Si Shopify ne répond pas (2 s au
 * plus), on laisse vendre : une panne chez Shopify ne doit pas bloquer les ventes.
 * Réponse gardée 30 secondes (plusieurs spectateurs qui appuient en même temps).
 */
class ShopifyStock
{
    public const MESSAGE = 'Cet article vient d’être vendu en boutique 😔';

    /** true = on peut vendre ; false = plus de stock (annonce masquée). */
    public static function disponible(Listing $listing): bool
    {
        if (blank($listing->shopify_variant_id)) {
            return true;
        }
        $b = ShopifyBoutique::pour($listing->user);
        if (! $b) {
            return true;
        }

        $cle = 'shopify:stock:' . $b->id . ':' . md5($listing->shopify_variant_id);
        $stock = Cache::get($cle, 'absent');
        if ($stock === 'absent') {
            try {
                $stock = app(ShopifyClient::class)->stockVariante($b, $listing->shopify_variant_id,
                    (int) config('services.shopify.timeout_achat', 2), 1);
                // null (stock non suivi) est mis en cache comme « illimité ».
                Cache::put($cle, $stock ?? 'illimite', (int) config('services.shopify.cache_dispo_secondes', 30));
            } catch (ShopifyException $e) {
                Log::warning('Shopify : stock non vérifié à l\'achat', ['listing_id' => $listing->id, 'erreur' => $e->codeCourt]);

                return true;
            } catch (\Throwable $e) {
                Log::warning('Shopify : stock non vérifié à l\'achat', ['listing_id' => $listing->id, 'erreur' => class_basename($e)]);

                return true;
            }
        }

        if ($stock === null || $stock === 'illimite') {
            return true;
        }

        // Les ventes d'ici pas encore transmises à Shopify ne sont pas décomptées là-bas.
        $reste = (int) $stock - ShopifyCatalogue::ventesNonTransmises($listing->user_id, $listing->shopify_variant_id);
        if ($reste > 0) {
            return true;
        }

        if ($listing->status === 'published') {
            ShopifyCatalogue::masquer($listing);
        }
        Log::info('Shopify : achat refusé, plus de stock', ['listing_id' => $listing->id]);

        return false;
    }
}
