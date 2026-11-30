<?php

namespace App\Jobs;

use App\Services\ShopifyException;
use App\Support\AdminEvent;
use App\Support\Shopify\ShopifyCommandes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Vente remboursée / annulée : la commande Shopify est annulée, l'article remis en stock. */
class AnnulerCommandeShopify implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public int $timeout = 60;

    public function __construct(public int $transactionId) {}

    public function handle(): void
    {
        try {
            ShopifyCommandes::annuler($this->transactionId);
        } catch (ShopifyException $e) {
            if ($this->job === null || $this->job->getConnectionName() === 'sync' || $this->attempts() >= $this->tries) {
                $this->alerter($e->codeCourt);

                return;
            }

            throw $e;
        }
    }

    public function failed(?\Throwable $e): void
    {
        $this->alerter($e instanceof ShopifyException ? $e->codeCourt : class_basename($e ?? new \RuntimeException));
    }

    private function alerter(string $code): void
    {
        AdminEvent::notify(
            'Shopify : annulation non faite',
            'La commande Shopify de la vente n°' . $this->transactionId . ' n’a pas pu être annulée (erreur : ' . $code . '). Le vendeur doit l’annuler à la main dans Shopify pour remettre l’article en stock.',
            null,
            'shopify_erreur',
        );
    }
}
