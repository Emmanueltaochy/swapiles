<?php

namespace App\Jobs;

use App\Models\Transaction;
use App\Services\ShopifyException;
use App\Support\AdminEvent;
use App\Support\Shopify\ShopifyCommandes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Crée dans Shopify la commande d'une vente payée (3 essais espacés). Après le
 * dernier échec : vente marquée « erreur », alerte admin (sans donnée
 * personnelle) et bouton « Renvoyer vers Shopify » pour le pro.
 */
class EnvoyerCommandeShopify implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public int $timeout = 60;

    public function __construct(public int $transactionId) {}

    public function handle(): void
    {
        try {
            ShopifyCommandes::envoyer($this->transactionId);
        } catch (ShopifyException $e) {
            // File synchrone (tests, secours) : pas de nouvel essai automatique,
            // l'erreur est déjà notée sur la vente.
            if ($this->job === null || $this->job->getConnectionName() === 'sync' || $this->attempts() >= $this->tries) {
                $this->alerter($e->codeCourt);

                return;
            }

            throw $e;
        }
    }

    public function failed(?\Throwable $e): void
    {
        $code = $e instanceof ShopifyException ? $e->codeCourt : class_basename($e ?? new \RuntimeException);
        Transaction::whereKey($this->transactionId)->whereNull('shopify_order_id')
            ->update(['shopify_statut' => 'erreur', 'shopify_erreur' => mb_substr($code, 0, 40)]);
        $this->alerter($code);
    }

    private function alerter(string $code): void
    {
        AdminEvent::notify(
            'Shopify : commande non créée',
            'La vente n°' . $this->transactionId . ' n’a pas pu être envoyée vers la boutique Shopify du vendeur (erreur : ' . $code . '). Le stock Shopify n’est pas décompté : renvoyer depuis la fiche de la vente.',
            null,
            'shopify_erreur',
        );
    }
}
