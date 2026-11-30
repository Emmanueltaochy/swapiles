<?php

namespace App\Services;

use App\Models\ShopifyBoutique;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * TOUS les appels à Shopify passent par ici (les tests les simulent avec Http::fake).
 *
 *  - Authentification : app créée par le pro dans le Dev Dashboard Shopify,
 *    « client credentials grant » : identifiant client + secret échangés côté
 *    serveur contre un jeton valable 24 h (POST /admin/oauth/access_token).
 *    Le jeton est gardé chiffré avec son expiration, renouvelé 1 h avant, et
 *    une fois sur un refus 401.
 *  - Point d'entrée : https://{boutique}.myshopify.com/admin/api/{version}/graphql.json
 *    avec l'en-tête X-Shopify-Access-Token.
 *  - Délai court (8 s ; 2 s pour la vérification au moment de l'achat).
 *  - Nouvel essai sur 429, 5xx et « THROTTLED », avec une pause qui double, et
 *    en respectant le crédit de requêtes que Shopify annonce (cost).
 *  - Les erreurs sont des codes courts (ShopifyException::code) : jamais le
 *    jeton, jamais de donnée personnelle dans un message ou un journal.
 */
class ShopifyClient
{
    /** Domaine attendu : nom-de-boutique.myshopify.com */
    public const DOMAINE_REGEX = '/^[a-z0-9][a-z0-9-]{0,98}\.myshopify\.com$/';

    /** Nettoie ce que le pro a collé (https://, /admin, majuscules). */
    public static function normaliserDomaine(?string $saisie): string
    {
        $d = mb_strtolower(trim((string) $saisie));
        $d = preg_replace('#^https?://#', '', $d);
        $d = explode('/', $d)[0];

        return $d;
    }

    public static function domaineValide(string $domaine): bool
    {
        return (bool) preg_match(self::DOMAINE_REGEX, $domaine);
    }

    // --- Jeton d'accès (client credentials grant) ------------------------------------

    /**
     * Échange identifiant client + secret contre un jeton d'accès.
     *
     * @return array{jeton:string, expire_at:\Illuminate\Support\Carbon}
     */
    public function obtenirJeton(string $domaine, string $clientId, string $secret): array
    {
        if (! self::domaineValide($domaine)) {
            throw new ShopifyException('domaine_invalide');
        }

        try {
            $r = Http::asForm()->acceptJson()
                ->timeout((int) config('services.shopify.timeout', 8))->connectTimeout(5)
                ->post('https://' . $domaine . '/admin/oauth/access_token', [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $secret,
                ]);
        } catch (ConnectionException) {
            throw new ShopifyException('reseau');
        }

        $jeton = $r->successful() ? $r->json('access_token') : null;
        if (is_string($jeton) && $jeton !== '') {
            $duree = max(60, (int) ($r->json('expires_in') ?? 86399));

            return ['jeton' => $jeton, 'expire_at' => now()->addSeconds($duree)];
        }

        // Codes d'erreur OAuth de Shopify (le corps peut être du JSON ou du texte).
        $corps = mb_strtolower(mb_substr($r->body(), 0, 2000));
        throw new ShopifyException(match (true) {
            str_contains($corps, 'shop_not_permitted') => 'boutique_hors_organisation',
            str_contains($corps, 'invalid_client') => 'identifiants_invalides',
            $r->status() === 404 => 'introuvable',
            $r->status() === 429 => 'limite',
            $r->serverError() => 'serveur',
            in_array($r->status(), [400, 401, 403], true) => 'identifiants_invalides',
            default => 'reponse_invalide',
        });
    }

    /** Jeton en cours de validité (renouvelé 1 h avant l'expiration, ou si $forcer). */
    public function jeton(ShopifyBoutique $b, bool $forcer = false): string
    {
        $marge = now()->addHour();
        if (! $forcer && filled($b->jeton) && $b->jeton_expire_at && $b->jeton_expire_at->gt($marge)) {
            return (string) $b->jeton;
        }

        return Cache::lock('shopify:jeton:' . $b->id, 15)->block(10, function () use ($b, $forcer, $marge) {
            // Un autre processus l'a peut-être renouvelé pendant l'attente.
            $frais = $b->fresh() ?? $b;
            $dejaRenouvele = filled($frais->jeton) && $frais->jeton_expire_at && $frais->jeton_expire_at->gt($marge)
                && (! $forcer || $frais->jeton !== $b->jeton);
            if ($dejaRenouvele) {
                $b->setRawAttributes($frais->getAttributes(), true);

                return (string) $frais->jeton;
            }

            $nouveau = $this->obtenirJeton($b->domaine, (string) $b->client_id, (string) $b->client_secret);
            $b->forceFill(['jeton' => $nouveau['jeton'], 'jeton_expire_at' => $nouveau['expire_at']])->save();

            return $nouveau['jeton'];
        });
    }

    // --- Requêtes métier ------------------------------------------------------------

    /**
     * Vérifie domaine + identifiant client + secret : obtient un jeton, puis
     * le nom de la boutique et son emplacement principal.
     *
     * @return array{nom:string, location_id:?string, jeton:string, expire_at:\Illuminate\Support\Carbon}
     */
    public function verifier(string $domaine, string $clientId, string $secret): array
    {
        $acces = $this->obtenirJeton($domaine, $clientId, $secret);
        $data = $this->executer($domaine, $acces['jeton'], <<<'GQL'
            query Verification {
              shop { name }
              location { id name }
            }
            GQL);

        if (blank($data['shop']['name'] ?? null)) {
            throw new ShopifyException('reponse_invalide');
        }

        return ['nom' => (string) $data['shop']['name'], 'location_id' => $data['location']['id'] ?? null] + $acces;
    }

    /**
     * Produits ACTIFS de la boutique, page par page (crédit de requête maîtrisé).
     *
     * @return \Generator<int, array>
     */
    public function produitsActifs(ShopifyBoutique $b): \Generator
    {
        $parPage = max(1, (int) config('services.shopify.produits_par_page', 5));
        $variantes = max(1, min(250, (int) config('services.shopify.variantes_par_produit', 100)));
        $photos = max(1, (int) config('services.shopify.photos_max', 8));
        $curseur = null;

        do {
            $data = $this->requete($b, <<<GQL
                query Produits(\$curseur: String) {
                  products(first: {$parPage}, after: \$curseur, query: "status:active") {
                    pageInfo { hasNextPage endCursor }
                    nodes {
                      id title descriptionHtml vendor productType status
                      media(first: {$photos}) { nodes { ... on MediaImage { image { url } } } }
                      variants(first: {$variantes}) {
                        nodes {
                          id title price inventoryQuantity
                          selectedOptions { name value }
                          media(first: 1) { nodes { ... on MediaImage { image { url } } } }
                          inventoryItem { id tracked }
                        }
                      }
                    }
                  }
                }
                GQL, ['curseur' => $curseur]);

            $page = $data['products'] ?? null;
            if (! is_array($page)) {
                throw new ShopifyException('reponse_invalide');
            }
            foreach ($page['nodes'] ?? [] as $produit) {
                yield $produit;
            }
            $curseur = ($page['pageInfo']['hasNextPage'] ?? false) ? ($page['pageInfo']['endCursor'] ?? null) : null;
        } while ($curseur !== null);
    }

    /**
     * Stock vendable d'une variante (null si le stock n'est pas suivi, donc
     * toujours disponible ; 0 si la variante ou le produit n'est plus actif).
     */
    public function stockVariante(ShopifyBoutique $b, string $variantId, ?int $timeout = null, ?int $essais = null): ?int
    {
        $data = $this->requete($b, <<<'GQL'
            query Stock($id: ID!) {
              productVariant(id: $id) {
                id inventoryQuantity
                inventoryItem { tracked }
                product { status }
              }
            }
            GQL, ['id' => $variantId], $timeout, $essais);

        $v = $data['productVariant'] ?? null;
        if (! $v || ($v['product']['status'] ?? 'ACTIVE') !== 'ACTIVE') {
            return 0;
        }
        if (! ($v['inventoryItem']['tracked'] ?? true)) {
            return null;
        }

        return max(0, (int) ($v['inventoryQuantity'] ?? 0));
    }

    /** Commande déjà créée pour cette vente (étiquette unique), sinon null. */
    public function commandeParEtiquette(ShopifyBoutique $b, string $etiquette): ?string
    {
        $data = $this->requete($b, <<<'GQL'
            query CommandeExistante($q: String!) {
              orders(first: 1, query: $q) { nodes { id } }
            }
            GQL, ['q' => 'tag:' . $etiquette]);

        return $data['orders']['nodes'][0]['id'] ?? null;
    }

    /**
     * Crée la commande (payée) dans Shopify : le stock est décrémenté, aucun
     * e-mail n'est envoyé au client par Shopify.
     *
     * @return string identifiant de la commande (gid://shopify/Order/…)
     */
    public function creerCommande(ShopifyBoutique $b, array $commande): string
    {
        $data = $this->requete($b, <<<'GQL'
            mutation CreerCommande($order: OrderCreateOrderInput!, $options: OrderCreateOptionsInput) {
              orderCreate(order: $order, options: $options) {
                order { id }
                userErrors { field message }
              }
            }
            GQL, [
            'order' => $commande,
            'options' => [
                'inventoryBehaviour' => 'DECREMENT_OBEYING_POLICY',
                'sendReceipt' => false,
                'sendFulfillmentReceipt' => false,
            ],
        ]);

        if (! empty($data['orderCreate']['userErrors'])) {
            throw new ShopifyException('commande_refusee');
        }
        $id = $data['orderCreate']['order']['id'] ?? null;
        if (blank($id)) {
            throw new ShopifyException('reponse_invalide');
        }

        return (string) $id;
    }

    /** Annule la commande : stock rendu, pas de remboursement Shopify, pas d'e-mail. */
    public function annulerCommande(ShopifyBoutique $b, string $orderId, string $note): void
    {
        $data = $this->requete($b, <<<'GQL'
            mutation AnnulerCommande($orderId: ID!, $staffNote: String) {
              orderCancel(orderId: $orderId, reason: OTHER, restock: true, notifyCustomer: false, refundMethod: { originalPaymentMethodsRefund: false }, staffNote: $staffNote) {
                job { id }
                orderCancelUserErrors { field message code }
              }
            }
            GQL, ['orderId' => $orderId, 'staffNote' => mb_substr($note, 0, 255)]);

        if (! empty($data['orderCancel']['orderCancelUserErrors'])) {
            throw new ShopifyException('annulation_refusee');
        }
    }

    // --- Transport ------------------------------------------------------------------

    public function requete(ShopifyBoutique $b, string $query, array $variables = [], ?int $timeout = null, ?int $essais = null): array
    {
        try {
            return $this->executer($b->domaine, $this->jeton($b), $query, $variables, $timeout, $essais);
        } catch (ShopifyException $e) {
            if ($e->codeCourt !== 'jeton_invalide') {
                throw $e;
            }

            // Jeton refusé (révoqué, app réinstallée…) : un seul renouvellement, puis on réessaie.
            return $this->executer($b->domaine, $this->jeton($b, true), $query, $variables, $timeout, $essais);
        }
    }

    public function executer(string $domaine, string $jeton, string $query, array $variables = [], ?int $timeout = null, ?int $essais = null): array
    {
        if (! self::domaineValide($domaine)) {
            throw new ShopifyException('domaine_invalide');
        }

        $version = (string) config('services.shopify.api_version', '2026-10');
        $url = 'https://' . $domaine . '/admin/api/' . $version . '/graphql.json';
        $timeout ??= (int) config('services.shopify.timeout', 8);
        $essais = max(1, $essais ?? (int) config('services.shopify.essais', 3));
        $pause = max(0, (int) config('services.shopify.pause_ms', 1000));

        $derniere = null;
        for ($essai = 1; $essai <= $essais; $essai++) {
            try {
                $reponse = Http::withHeaders(['X-Shopify-Access-Token' => $jeton])
                    ->acceptJson()
                    ->timeout($timeout)
                    ->connectTimeout(min($timeout, 5))
                    ->post($url, ['query' => $query, 'variables' => (object) $variables]);
            } catch (ConnectionException) {
                $derniere = new ShopifyException('reseau');
                $this->patienter($pause, $essai, $essais);

                continue;
            }

            $code = $this->codeErreur($reponse);
            if ($code === null) {
                $this->respecterCredit($reponse);

                return (array) $reponse->json('data');
            }

            $derniere = new ShopifyException($code);
            if (! in_array($code, ['limite', 'serveur'], true)) {
                throw $derniere;
            }
            $attente = (int) ceil((float) $reponse->header('Retry-After') * 1000);
            $this->patienter(max($attente, $pause), $essai, $essais);
        }

        throw $derniere ?? new ShopifyException('inconnue');
    }

    private function codeErreur(Response $r): ?string
    {
        if (in_array($r->status(), [401, 403], true)) {
            return 'jeton_invalide';
        }
        if ($r->status() === 402) {
            return 'boutique_suspendue';
        }
        if ($r->status() === 404) {
            return 'introuvable';
        }
        if ($r->status() === 429) {
            return 'limite';
        }
        if ($r->serverError()) {
            return 'serveur';
        }
        if (! $r->successful() || ! is_array($r->json())) {
            return 'reponse_invalide';
        }

        $erreurs = (array) $r->json('errors', []);
        if ($erreurs !== []) {
            // « errors » peut être un texte (jeton invalide) ou une liste.
            if (is_string($r->json('errors'))) {
                return 'jeton_invalide';
            }
            foreach ($erreurs as $e) {
                $c = $e['extensions']['code'] ?? null;
                if ($c === 'THROTTLED') {
                    return 'limite';
                }
                if ($c === 'ACCESS_DENIED') {
                    return 'droits_manquants';
                }
            }

            return 'requete_refusee';
        }

        return null;
    }

    /**
     * Shopify annonce le crédit restant (seau qui se remplit de restoreRate
     * points par seconde) : si la prochaine requête risque de dépasser, on
     * attend ce qu'il faut.
     */
    private function respecterCredit(Response $r): void
    {
        $cout = $r->json('extensions.cost');
        if (! is_array($cout)) {
            return;
        }
        $dispo = (float) ($cout['throttleStatus']['currentlyAvailable'] ?? PHP_INT_MAX);
        $recharge = max(1.0, (float) ($cout['throttleStatus']['restoreRate'] ?? 50));
        $besoin = (float) ($cout['requestedQueryCost'] ?? 0);
        if ($besoin > 0 && $dispo < $besoin) {
            $this->dormir((int) min(10000, ceil(($besoin - $dispo) / $recharge * 1000)));
        }
    }

    private function patienter(int $pauseMs, int $essai, int $essais): void
    {
        if ($essai < $essais) {
            $this->dormir($pauseMs * (2 ** ($essai - 1)));
        }
    }

    protected function dormir(int $ms): void
    {
        if ($ms > 0 && config('services.shopify.pause_ms', 1000) > 0) {
            usleep($ms * 1000);
        }
    }
}
