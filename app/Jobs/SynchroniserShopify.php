<?php

namespace App\Jobs;

use App\Models\ShopifyBoutique;
use App\Support\Shopify\ShopifyCatalogue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Import demandé par le pro (bouton « Importer mes produits »). */
class SynchroniserShopify implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function __construct(public int $boutiqueId) {}

    public function uniqueId(): string
    {
        return (string) $this->boutiqueId;
    }

    public function handle(): void
    {
        if ($b = ShopifyBoutique::with('user')->find($this->boutiqueId)) {
            ShopifyCatalogue::synchroniser($b);
        }
    }
}
