<?php

namespace App\Filament\Pages;

use App\Models\ShopifyBoutique;
use App\Models\Transaction;
use Filament\Pages\Page;

/**
 * Boutiques Shopify connectées par les pros (lecture seule, jeton jamais affiché).
 */
class BoutiquesShopify extends Page
{
    protected static ?string $navigationLabel = 'Boutiques Shopify';

    protected static ?string $title = 'Boutiques Shopify connectées';

    protected static ?string $slug = 'boutiques-shopify';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static string | \UnitEnum | null $navigationGroup = 'Valeur & marché';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.boutiques-shopify';

    public function getSubheading(): ?string
    {
        return 'Import du catalogue toutes les 15 minutes, commande créée dans Shopify à chaque vente payée.';
    }

    public function getViewData(): array
    {
        return [
            'boutiques' => ShopifyBoutique::query()->with('user:id,name,pro_raison_sociale')->orderByDesc('connectee_at')->get(),
            'erreurs' => Transaction::query()->where('shopify_statut', 'erreur')->count(),
        ];
    }
}
