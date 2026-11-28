<?php

namespace Tests\Unit;

use App\Support\OrderPricing;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ventes en LIVE : l'acheteur paie le prix annoncé ; Swap'Îles retient sur le
 * vendeur 10 % + 0,30 € par article. Test obligatoire (calcul d'argent).
 */
class OrderPricingLiveTest extends TestCase
{
    /** @return array<string,array{0:int,1:int,2:int}> [prix, frais, part vendeur] en centimes */
    public static function cas(): array
    {
        return [
            '10 €' => [1000, 130, 870],
            '30 €' => [3000, 330, 2670],
            '2 €' => [200, 50, 150],
            '1 €' => [100, 40, 60],
            '0,99 € (0,099 → 0,10)' => [99, 40, 59],
            '0,20 € : jamais plus que le prix' => [20, 20, 0],
            '150 € (pas de plafond)' => [15000, 1530, 13470],
        ];
    }

    #[DataProvider('cas')]
    public function test_prix_annonce_et_frais_au_vendeur(int $prix, int $frais, int $vendeur): void
    {
        config(['pricing.live_commission_rate' => 0.10, 'pricing.live_commission_fixe' => 0.30]);
        $p = OrderPricing::live($prix, 0, 0, false);

        $this->assertSame($prix, $p->totalCents(), 'L’acheteur paie le prix annoncé.');
        $this->assertSame(0, $p->protectionCents(), 'Protection comprise : rien d’ajouté.');
        $this->assertSame($frais, $p->commissionCents());
        $this->assertSame($vendeur, $p->sellerCents());
        $this->assertSame($prix, $p->commissionCents() + $p->sellerCents(), 'Rien ne se perd.');
    }

    public function test_livraison_et_point_relais(): void
    {
        config(['pricing.live_commission_rate' => 0.10, 'pricing.live_commission_fixe' => 0.30]);

        // Livraison par le vendeur : payée par l'acheteur, elle revient au vendeur, sans frais dessus.
        $p = OrderPricing::live(2000, 500, 0, true);
        $this->assertSame(2500, $p->totalCents());
        $this->assertSame(230, $p->commissionCents());
        $this->assertSame(1770 + 500, $p->sellerCents());

        // Point relais : en plus pour l'acheteur, hors part du vendeur.
        $r = OrderPricing::live(2000, 0, 300, false);
        $this->assertSame(2300, $r->totalCents());
        $this->assertSame(1770, $r->sellerCents());
    }

    public function test_taux_reglable(): void
    {
        config(['pricing.live_commission_rate' => 0.08, 'pricing.live_commission_fixe' => 0.0]);
        $this->assertSame(80, OrderPricing::live(1000, 0, 0, false)->commissionCents());
        $this->assertSame(1000, OrderPricing::liveFromEuros(10.0, 0.0, 0.0, false)->totalCents());
    }
}
