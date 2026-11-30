<?php

namespace App\Services;

/**
 * Erreur Shopify réduite à un code court (jeton_invalide, reseau, limite,
 * serveur, commande_refusee…). Le message ne contient jamais le jeton ni de
 * donnée personnelle : on peut le journaliser et le stocker tel quel.
 */
class ShopifyException extends \RuntimeException
{
    public function __construct(public readonly string $codeCourt)
    {
        parent::__construct('shopify:' . $codeCourt);
    }

    /** Message simple pour le pro. */
    public static function libelle(?string $code): string
    {
        return match ($code) {
            null => '',
            'identifiants_invalides' => 'Identifiant client ou secret refusé par Shopify. Copiez-les à nouveau depuis « Paramètres » de l’app Swap’Îles dans le Dev Dashboard.',
            'boutique_hors_organisation' => 'Shopify refuse l’accès : l’app Swap’Îles n’appartient pas à la même organisation que cette boutique. Créez l’app depuis l’administration de CETTE boutique (Paramètres → Applications → Développer des applications), installez-la, puis réessayez.',
            'jeton_invalide' => 'Shopify refuse l’accès à la boutique. Vérifiez que l’app Swap’Îles est toujours installée, puis reconnectez-la.',
            'droits_manquants' => 'Il manque des autorisations à l’app Swap’Îles : dans sa version, cochez read_products, read_inventory, read_locations, read_orders et write_orders, publiez la version, puis réessayez.',
            'introuvable', 'domaine_invalide' => 'Boutique introuvable : vérifiez l’adresse en .myshopify.com.',
            'boutique_suspendue' => 'La boutique Shopify est suspendue ou fermée.',
            'limite' => 'Shopify demande de ralentir. Nouvel essai automatique dans quelques minutes.',
            'serveur', 'reseau' => 'Shopify ne répond pas pour le moment. Nouvel essai automatique dans quelques minutes.',
            'commande_refusee' => 'Shopify a refusé de créer la commande.',
            'annulation_refusee' => 'Shopify a refusé d’annuler la commande.',
            default => 'Erreur Shopify (' . $code . ').',
        };
    }
}
