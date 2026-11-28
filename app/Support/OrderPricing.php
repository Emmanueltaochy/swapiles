<?php

namespace App\Support;

/**
 * Source de vérité UNIQUE des montants d'une commande, en CENTIMES (entiers).
 *
 * Règles (validées produit) :
 *   protection = clamp( round(prix * rate, 2, HALF_UP), floor, cap )
 *   commission vendeur = 0  -> le vendeur reçoit exactement le prix affiché
 *   total = prix + protection + livraison
 *   remboursement acheteur = prix + protection (intégral ; les frais Stripe
 *                            ne sont pas restitués par Stripe -> coût variable)
 *
 * Cette valeur est calculée UNE SEULE FOIS côté serveur. Elle alimente à la
 * fois l'affichage (fiche, récap tunnel) ET le montant du PaymentIntent. Elle
 * n'est jamais recalculée côté client : le montant envoyé à Stripe est
 * TOUJOURS égal au « Total à payer » affiché.
 */
class OrderPricing
{
    private function __construct(
        public readonly int $itemCents,
        public readonly int $protectionCents,
        public readonly int $shippingCents,
        public readonly int $relayFeeCents = 0,
        // Parrainage : protection acheteur offerte (montant non facturé).
        public readonly int $protectionOfferteCents = 0,
        // Crédit du portefeuille déduit du total (payé par Swap'Îles).
        public readonly int $creditCents = 0,
        // Vendeur professionnel : commission Swap'Îles retenue sur sa part.
        public readonly int $commissionCents = 0,
        // Vendeur professionnel qui livre lui-même : la livraison lui revient.
        public readonly int $livraisonVendeurCents = 0,
    ) {
    }

    /**
     * Vente d'un PROFESSIONNEL (voir ComptePro) :
     *   protection acheteur = la même qu'entre particuliers (payée par l'acheteur)
     *   commission = round(prix × taux, au centime, HALF_UP), retenue sur la part du pro
     *   total = prix + protection + livraison (+ frais de point relais)
     *   pro = prix − commission (+ livraison s'il livre lui-même)
     */
    public static function pro(int $itemCents, int $shippingCents, int $relayFeeCents, float $taux, bool $livraisonAuVendeur): self
    {
        $itemCents = max(0, $itemCents);
        $shippingCents = max(0, $shippingCents);
        $relayFeeCents = max(0, $relayFeeCents);
        $taux = max(0.0, min(1.0, $taux));

        $commission = self::eurosToCents(round(($itemCents / 100) * $taux, 2, PHP_ROUND_HALF_UP));
        $commission = max(0, min($itemCents, $commission));

        return new self($itemCents, self::protectionFor($itemCents), $shippingCents, $relayFeeCents, 0, 0, $commission, $livraisonAuVendeur ? $shippingCents : 0);
    }

    /**
     * Vente pendant un LIVE (particulier ou pro) : prix annoncé = prix payé.
     *   protection acheteur = comprise (aucun frais ajouté pour l'acheteur)
     *   frais Swap'Îles = round(prix × taux, au centime, HALF_UP) + fixe, retenus
     *                     sur la part du vendeur, jamais plus que le prix
     *   total = prix + livraison (+ frais de point relais)
     *   vendeur = prix − frais (+ livraison s'il livre lui-même)
     */
    public static function live(int $itemCents, int $shippingCents, int $relayFeeCents, bool $livraisonAuVendeur, ?float $taux = null, ?int $fixeCents = null): self
    {
        $itemCents = max(0, $itemCents);
        $shippingCents = max(0, $shippingCents);
        $relayFeeCents = max(0, $relayFeeCents);
        $taux = max(0.0, min(1.0, $taux ?? (float) config('pricing.live_commission_rate', 0.10)));
        $fixeCents = max(0, $fixeCents ?? self::eurosToCents((float) config('pricing.live_commission_fixe', 0.30)));

        $frais = self::eurosToCents(round(($itemCents / 100) * $taux, 2, PHP_ROUND_HALF_UP)) + $fixeCents;
        $frais = max(0, min($itemCents, $frais));

        return new self($itemCents, 0, $shippingCents, $relayFeeCents, 0, 0, $frais, $livraisonAuVendeur ? $shippingCents : 0);
    }

    public static function liveFromEuros(float $itemEuros, float $shippingEuros, float $relayFeeEuros, bool $livraisonAuVendeur): self
    {
        return self::live(self::eurosToCents($itemEuros), self::eurosToCents($shippingEuros), self::eurosToCents($relayFeeEuros), $livraisonAuVendeur);
    }

    public static function proFromEuros(float $itemEuros, float $shippingEuros, float $relayFeeEuros, float $taux, bool $livraisonAuVendeur): self
    {
        return self::pro(self::eurosToCents($itemEuros), self::eurosToCents($shippingEuros), self::eurosToCents($relayFeeEuros), $taux, $livraisonAuVendeur);
    }

    /**
     * Parrainage : la protection acheteur est offerte au filleul. Le montant
     * offert est gardé pour l'affichage et le suivi.
     */
    public function sansProtection(): self
    {
        return new self($this->itemCents, 0, $this->shippingCents, $this->relayFeeCents, $this->protectionCents + $this->protectionOfferteCents, 0, $this->commissionCents, $this->livraisonVendeurCents);
    }

    /**
     * Crédit du portefeuille, plafonné pour laisser au moins le minimum
     * accepté par Stripe (0,50 €) à payer par carte.
     */
    public function avecCredit(int $disponibleCents): self
    {
        $minimum = (int) config('referral.paiement_minimum_centimes', 50);
        $credit = max(0, min($disponibleCents, $this->totalCents() - $minimum));

        return new self($this->itemCents, $this->protectionCents, $this->shippingCents, $this->relayFeeCents, $this->protectionOfferteCents, $credit, $this->commissionCents, $this->livraisonVendeurCents);
    }

    /**
     * Livraison faite par le vendeur lui-même (particulier, live) : les frais
     * de livraison lui reviennent en plus du prix de l'article.
     */
    public function livraisonAuVendeur(): self
    {
        return new self($this->itemCents, $this->protectionCents, $this->shippingCents, $this->relayFeeCents, $this->protectionOfferteCents, $this->creditCents, $this->commissionCents, $this->shippingCents);
    }

    public function protectionOfferteCents(): int
    {
        return $this->protectionOfferteCents;
    }

    public function creditCents(): int
    {
        return $this->creditCents;
    }

    /** Montant réellement débité sur la carte (total − crédit). */
    public function aPayerCents(): int
    {
        return $this->totalCents() - $this->creditCents;
    }

    public function protectionOfferteEuros(): float
    {
        return $this->protectionOfferteCents / 100;
    }

    public function creditEuros(): float
    {
        return $this->creditCents / 100;
    }

    public function aPayerEuros(): float
    {
        return $this->aPayerCents() / 100;
    }

    /** Construit depuis des montants en CENTIMES. */
    public static function make(int $itemCents, int $shippingCents = 0, int $relayFeeCents = 0): self
    {
        $itemCents = max(0, $itemCents);
        $shippingCents = max(0, $shippingCents);
        $relayFeeCents = max(0, $relayFeeCents);

        return new self($itemCents, self::protectionFor($itemCents), $shippingCents, $relayFeeCents);
    }

    /** Construit depuis des montants en EUROS (float). */
    public static function fromEuros(float $itemEuros, float $shippingEuros = 0.0, float $relayFeeEuros = 0.0): self
    {
        return self::make(
            self::eurosToCents($itemEuros),
            self::eurosToCents($shippingEuros),
            self::eurosToCents($relayFeeEuros),
        );
    }

    /**
     * Protection acheteur, en centimes.
     * Ordre STRICT : round(prix * rate, 2, HALF_UP) PUIS clamp(floor, cap).
     */
    public static function protectionFor(int $itemCents): int
    {
        $rate = (float) config('pricing.protection_rate', 0.10);
        $floorCents = self::eurosToCents((float) config('pricing.protection_floor', 0.50));
        $capCents = self::eurosToCents((float) config('pricing.protection_cap', 15.00));

        // 1) round au centime, HALF_UP (comportement par défaut de round() en PHP).
        $rawEuros = round(($itemCents / 100) * $rate, 2, PHP_ROUND_HALF_UP);
        $rawCents = self::eurosToCents($rawEuros);

        // 2) clamp.
        return max($floorCents, min($capCents, $rawCents));
    }

    // ----- Montants dérivés (centimes) -----

    public function itemCents(): int
    {
        return $this->itemCents;
    }

    public function protectionCents(): int
    {
        return $this->protectionCents;
    }

    public function shippingCents(): int
    {
        return $this->shippingCents;
    }

    /** Frais de point relais (commerçant + plateforme), ajoutés au total. */
    public function relayFeeCents(): int
    {
        return $this->relayFeeCents;
    }

    public function totalCents(): int
    {
        return $this->itemCents + $this->protectionCents + $this->shippingCents + $this->relayFeeCents;
    }

    /**
     * Commission vendeur : 0 entre particuliers (le vendeur touche exactement
     * le prix de l'article) ; pour un pro, la commission Swap'Îles.
     */
    public function commissionCents(): int
    {
        return $this->commissionCents;
    }

    /** Part du vendeur : prix − commission (+ livraison s'il livre lui-même). */
    public function sellerCents(): int
    {
        return $this->itemCents - $this->commissionCents + $this->livraisonVendeurCents;
    }

    public function commissionEuros(): float
    {
        return $this->commissionCents / 100;
    }

    /** Remboursement acheteur en cas d'annulation : prix + protection (intégral). */
    public function refundCents(): int
    {
        return $this->itemCents + $this->protectionCents;
    }

    // ----- Accès en euros (affichage / stockage colonnes DECIMAL) -----

    public function itemEuros(): float
    {
        return $this->itemCents / 100;
    }

    public function protectionEuros(): float
    {
        return $this->protectionCents / 100;
    }

    public function shippingEuros(): float
    {
        return $this->shippingCents / 100;
    }

    public function relayFeeEuros(): float
    {
        return $this->relayFeeCents / 100;
    }

    public function totalEuros(): float
    {
        return $this->totalCents() / 100;
    }

    public function sellerEuros(): float
    {
        return $this->sellerCents() / 100;
    }

    public function refundEuros(): float
    {
        return $this->refundCents() / 100;
    }

    // ----- Conversion -----

    public static function eurosToCents(float $euros): int
    {
        return (int) round($euros * 100, 0, PHP_ROUND_HALF_UP);
    }
}
