<?php

namespace Tests\Unit;

use App\Support\OrderPricing;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Montants d'une vente de PROFESSIONNEL : l'acheteur paie la protection
 * acheteur (comme entre particuliers), et la commission Swap'Îles est retenue
 * sur la part du pro. Tests obligatoires (calcul d'argent).
 */
class OrderPricingProTest extends TestCase
{
    /** @return array<string,array{0:int,1:float,2:int,3:int,4:int}> [prix, taux, commission, part pro, protection] en centimes */
    public static function cas(): array
    {
        return [
            '89 € à 5 %' => [8900, 0.05, 445, 8455, 890],
            '10 € à 5 %' => [1000, 0.05, 50, 950, 100],
            '0,99 € à 5 % (arrondi 0,0495 → 0,05)' => [99, 0.05, 5, 94, 50],
            '19,90 € à 8 %' => [1990, 0.08, 159, 1831, 199],
            '0,10 € à 5 % (0,005 → 0,01)' => [10, 0.05, 1, 9, 50],
            'taux 0 %' => [5000, 0.0, 0, 5000, 500],
        ];
    }

    #[DataProvider('cas')]
    public function test_commission_et_part_du_pro(int $prix, float $taux, int $commission, int $partPro, int $protection): void
    {
        $p = OrderPricing::pro($prix, 0, 0, $taux, false);

        $this->assertSame($protection, $p->protectionCents(), 'Protection acheteur : 10 %, min 0,50 €, max 15 €, comme entre particuliers.');
        $this->assertSame($prix + $protection, $p->totalCents(), 'Le client paie prix + protection.');
        $this->assertSame($commission, $p->commissionCents());
        $this->assertSame($partPro, $p->sellerCents());
        $this->assertSame($prix, $p->commissionCents() + $p->sellerCents(), 'Rien ne se perd : commission + part du pro = prix.');
    }

    public function test_livraison_du_pro_lui_revient(): void
    {
        // Basket 89 €, livraison du pro 5 € : le client paie 89 + 8,90 + 5 = 102,90 €.
        $p = OrderPricing::pro(8900, 500, 0, 0.05, true);

        $this->assertSame(10290, $p->totalCents());
        $this->assertSame(445, $p->commissionCents(), 'Commission sur le prix de l’article seulement, pas sur la livraison.');
        $this->assertSame(8455 + 500, $p->sellerCents());
    }

    public function test_colissimo_ne_revient_pas_au_pro(): void
    {
        // Colissimo : le port payé par le client sert à l'étiquette, pas au pro.
        $p = OrderPricing::pro(8900, 1250, 0, 0.05, false);

        $this->assertSame(11040, $p->totalCents());
        $this->assertSame(8455, $p->sellerCents());
    }

    public function test_point_relais_frais_en_plus_et_hors_part_du_pro(): void
    {
        $p = OrderPricing::pro(2000, 0, 300, 0.05, false);

        $this->assertSame(2500, $p->totalCents(), '20 € + 2 € de protection + 3 € de relais.');
        $this->assertSame(100, $p->commissionCents());
        $this->assertSame(1900, $p->sellerCents());
    }

    public function test_credit_portefeuille_ne_change_pas_la_part_du_pro(): void
    {
        $p = OrderPricing::pro(8900, 0, 0, 0.05, false)->avecCredit(1000);

        $this->assertSame(1000, $p->creditCents());
        $this->assertSame(8790, $p->aPayerCents(), 'Le crédit est payé par Swap’Îles, pas par le pro.');
        $this->assertSame(445, $p->commissionCents());
        $this->assertSame(8455, $p->sellerCents());
    }

    public function test_euros_et_bornes(): void
    {
        $p = OrderPricing::proFromEuros(89.0, 5.0, 0.0, 0.05, true);
        $this->assertSame(102.9, $p->totalEuros());
        $this->assertSame(4.45, $p->commissionEuros());
        $this->assertSame(89.55, $p->sellerEuros());

        // Taux absurde : la commission ne dépasse jamais le prix.
        $this->assertSame(1000, OrderPricing::pro(1000, 0, 0, 3.0, false)->commissionCents());
        $this->assertSame(0, OrderPricing::pro(1000, 0, 0, -1.0, false)->commissionCents());
    }

    public function test_entre_particuliers_rien_ne_change(): void
    {
        $p = OrderPricing::fromEuros(89.0);

        $this->assertSame(0, $p->commissionCents());
        $this->assertSame(8900, $p->sellerCents());
        $this->assertSame(890, $p->protectionCents());
        $this->assertSame(9790, $p->totalCents());
    }

    public function test_pro_parrainage_protection_offerte(): void
    {
        $p = OrderPricing::pro(1000, 0, 0, 0.05, false)->sansProtection();

        $this->assertSame(0, $p->protectionCents());
        $this->assertSame(100, $p->protectionOfferteCents());
        $this->assertSame(1000, $p->totalCents());
        $this->assertSame(950, $p->sellerCents(), 'La commission reste due par le pro.');
    }
}
