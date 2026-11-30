<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\LiveSession;
use App\Models\ShopifyBoutique;
use App\Models\Transaction;
use App\Models\User;
use App\Support\LiveRemise;
use App\Support\Shopify\ShopifyCatalogue;
use App\Support\Shopify\ShopifyStock;
use App\Support\TransactionPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Intégration Shopify des pros : connexion par app du Dev Dashboard (client
 * credentials grant ; secret et jeton chiffrés, jamais affichés, jeton renouvelé),
 * import du catalogue (une annonce par variante en stock, sans SKU), commande
 * Shopify à chaque vente payée (sans doublon, lots, lives), annulation au
 * remboursement, vérification du stock au moment d'acheter.
 */
class ShopifyIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const DOMAINE = 'my-foot-run.myshopify.com';

    private const CLIENT_ID = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';

    private const SECRET = 'faux-secret-0123456789abcdef0123456789abcdef';

    /** Jeton actuellement accepté par le faux Shopify (null = aucun émis). */
    private ?string $jetonActif = null;

    private int $jetonsEmis = 0;

    private const JPEG = "\xFF\xD8\xFF\xE0-fausse-photo";

    private const V41 = 'gid://shopify/ProductVariant/41';

    private const V42 = 'gid://shopify/ProductVariant/42';

    private const V43 = 'gid://shopify/ProductVariant/43';

    private User $pro;

    /** Produits « actifs » renvoyés par Shopify. */
    private array $produits = [];

    /** Stock par variante (null = stock non suivi). */
    private array $stocks = [];

    private array $commandes = [];

    private array $annulations = [];

    private array $existantes = [];

    private bool $panne = false;

    private bool $panneCommande = false;

    private array $journal = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('public');
        config(['services.shopify.pause_ms' => 0, 'features.defer_kyc' => true,
            'pricing.protection_rate' => 0.10, 'pricing.protection_floor' => 0.50, 'pricing.protection_cap' => 15.00, 'pricing.pro_commission_rate' => 0.05]);

        $this->pro = $this->membre('My Foot Run', [
            'pro_raison_sociale' => 'MY FOOT RUN SAS', 'pro_siret' => '73282932000074', 'pro_adresse' => '12 rue du Port, 97460 Saint-Paul',
            'pro_retrait_boutique' => false, 'pro_livraison' => true, 'pro_livraison_prix' => 5, 'pro_valide_at' => now(),
        ]);

        $this->produits = [[
            'id' => 'gid://shopify/Product/7', 'title' => 'Basket running Pegasus', 'descriptionHtml' => '<p>Amorti <strong>réactif</strong> pour vos sorties.</p>',
            'vendor' => 'Nike', 'productType' => 'Chaussures', 'status' => 'ACTIVE',
            // Médias du produit : photos (MediaImage) ; une vidéo n'a pas d'image et est ignorée.
            'media' => ['nodes' => [['image' => ['url' => 'https://cdn.shopify.com/p/principale.jpg?v=1']], [],
                ['image' => ['url' => 'https://cdn.shopify.com/p/profil.jpg?v=1']], ['image' => ['url' => 'https://cdn.shopify.com/p/v41.jpg?v=9']]]],
            'variants' => [
                // Aucune variante n'a de SKU : le lien se fait par les identifiants Shopify.
                ['id' => self::V41, 'title' => '41', 'price' => '89.90', 'selectedOptions' => [['name' => 'Pointure', 'value' => '41']],
                    'media' => ['nodes' => [['image' => ['url' => 'https://cdn.shopify.com/p/v41.jpg?v=2']]]], 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/141', 'tracked' => true]],
                ['id' => self::V42, 'title' => '42', 'price' => '89.90', 'selectedOptions' => [['name' => 'Pointure', 'value' => '42']],
                    'media' => ['nodes' => []], 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/142', 'tracked' => true]],
                ['id' => self::V43, 'title' => '43', 'price' => '89.90', 'selectedOptions' => [['name' => 'Pointure', 'value' => '43']],
                    'media' => ['nodes' => []], 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/143', 'tracked' => false]],
            ],
        ]];
        $this->stocks = [self::V41 => 2, self::V42 => 0, self::V43 => null];

        Event::listen(\Illuminate\Log\Events\MessageLogged::class, function ($e) {
            $this->journal[] = $e->message . ' ' . json_encode($e->context);
        });

        $this->fauxShopify();
    }

    // --- Faux Shopify ---------------------------------------------------------------

    private function fauxShopify(): void
    {
        Http::fake(function (Request $r) {
            if (str_starts_with($r->url(), 'https://cdn.shopify.com/')) {
                return Http::response(self::JPEG, 200, ['Content-Type' => 'image/jpeg']);
            }
            if ($this->panne) {
                throw new ConnectionException('Délai dépassé');
            }
            if (str_ends_with($r->url(), '.myshopify.com/admin/oauth/access_token')) {
                return $this->emettreJeton($r);
            }
            if (! str_contains($r->url(), '.myshopify.com/admin/api/2026-10/graphql.json')) {
                return Http::response('', 404);
            }
            if ($this->jetonActif === null || ($r->header('X-Shopify-Access-Token')[0] ?? null) !== $this->jetonActif) {
                return Http::response(['errors' => '[API] Invalid API key or access token (unrecognized login or wrong password)'], 401);
            }

            $q = (string) $r['query'];
            $v = (array) ($r['variables'] ?? []);
            $ok = fn (array $data) => Http::response(['data' => $data, 'extensions' => ['cost' => ['requestedQueryCost' => 10,
                'throttleStatus' => ['maximumAvailable' => 2000, 'currentlyAvailable' => 1990, 'restoreRate' => 100]]]]);

            return match (true) {
                str_contains($q, 'query Verification') => $ok(['shop' => ['name' => 'My Foot Run'], 'location' => ['id' => 'gid://shopify/Location/1', 'name' => 'Boutique Saint-Paul']]),
                str_contains($q, 'query Produits') => $ok(['products' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => $this->produitsShopify()]]),
                str_contains($q, 'query Stock') => $ok(['productVariant' => $this->varianteShopify($v['id'] ?? '')]),
                str_contains($q, 'query CommandeExistante') => $ok(['orders' => ['nodes' => isset($this->existantes[$v['q']]) ? [['id' => $this->existantes[$v['q']]]] : []]]),
                str_contains($q, 'mutation CreerCommande') => $this->creerCommande($v, $ok),
                str_contains($q, 'mutation AnnulerCommande') => $this->annuler($q, $v, $ok),
                default => Http::response(['errors' => [['message' => 'inconnu']]], 200),
            };
        });
    }

    /** POST /admin/oauth/access_token (client credentials grant), formulaire encodé. */
    private function emettreJeton(Request $r)
    {
        if (! str_contains($r->header('Content-Type')[0] ?? '', 'application/x-www-form-urlencoded') || $r['grant_type'] !== 'client_credentials') {
            return Http::response(['error' => 'invalid_request'], 400);
        }
        if (! str_starts_with($r->url(), 'https://' . self::DOMAINE . '/')) {
            return Http::response(['error' => 'shop_not_permitted', 'error_description' => 'Client credentials cannot be performed on this shop.'], 400);
        }
        if ($r['client_id'] !== self::CLIENT_ID || $r['client_secret'] !== self::SECRET) {
            return Http::response(['error' => 'invalid_client', 'error_description' => 'Client authentication failed.'], 401);
        }
        $this->jetonActif = 'jeton-acces-' . (++$this->jetonsEmis) . '-' . str_repeat('f', 24);

        return Http::response(['access_token' => $this->jetonActif, 'scope' => 'read_products,read_inventory,read_locations,read_orders,write_orders', 'expires_in' => 86399]);
    }

    private function produitsShopify(): array
    {
        return array_map(function ($p) {
            $p['variants'] = ['nodes' => array_map(fn ($v) => $v + ['inventoryQuantity' => (int) ($this->stocks[$v['id']] ?? 0)], $p['variants'])];

            return $p;
        }, array_filter($this->produits, fn ($p) => $p['status'] === 'ACTIVE'));
    }

    private function varianteShopify(string $id): ?array
    {
        if (! array_key_exists($id, $this->stocks)) {
            return null;
        }

        return ['id' => $id, 'inventoryQuantity' => (int) $this->stocks[$id], 'inventoryItem' => ['tracked' => $this->stocks[$id] !== null],
            'product' => ['status' => $this->produits[0]['status']]];
    }

    private function creerCommande(array $v, \Closure $ok)
    {
        if ($this->panneCommande) {
            return Http::response('Erreur interne', 500);
        }
        $this->commandes[] = $v;
        foreach ($v['order']['lineItems'] as $ligne) {
            if (($this->stocks[$ligne['variantId']] ?? null) !== null) {
                $this->stocks[$ligne['variantId']] -= $ligne['quantity'];
            }
        }

        return $ok(['orderCreate' => ['order' => ['id' => 'gid://shopify/Order/' . (1000 + count($this->commandes))], 'userErrors' => []]]);
    }

    private function annuler(string $q, array $v, \Closure $ok)
    {
        $this->annulations[] = ['query' => $q] + $v;

        return $ok(['orderCancel' => ['job' => ['id' => 'gid://shopify/Job/1'], 'orderCancelUserErrors' => []]]);
    }

    // --- Données --------------------------------------------------------------------

    private function membre(string $nom, array $plus = []): User
    {
        $u = User::create(['name' => $nom, 'email' => mb_strtolower(str_replace(' ', '', $nom)) . '@ex.com', 'password' => bcrypt('secret1234'),
            'territoire' => 'La Réunion', 'email_verified_at' => now()]);
        $u->forceFill($plus + ['stripe_account_id' => 'acct_test', 'stripe_charges_enabled' => true, 'stripe_payouts_enabled' => true])->save();

        return $u->fresh();
    }

    private function connecter(): ShopifyBoutique
    {
        return ShopifyBoutique::create(['user_id' => $this->pro->id, 'domaine' => self::DOMAINE, 'client_id' => self::CLIENT_ID, 'client_secret' => self::SECRET,
            'nom_boutique' => 'My Foot Run', 'connectee_at' => now()]);
    }

    private function annonce(string $variante): Listing
    {
        return Listing::where('shopify_variant_id', $variante)->where('status', 'published')->sole();
    }

    private function vente(Listing $l, array $plus = []): Transaction
    {
        $acheteur = User::where('email', 'marie@ex.com')->first() ?? $this->membre('Marie');

        return Transaction::create($plus + [
            'listing_id' => $l->id, 'seller_id' => $l->user_id, 'buyer_id' => $acheteur->id,
            'amount' => 104.00, 'buyer_protection_fee' => 9.00, 'shipping_fee' => 5.00, 'relay_fee' => 0,
            'commission' => 4.50, 'platform_commission' => 4.50, 'seller_amount' => 90.50, 'credit_utilise' => 0,
            'currency' => 'EUR', 'payment_method' => 'cb', 'status' => 'pending', 'shipping_status' => 'pending',
            'delivery_method' => 'livraison_pro', 'vendeur_pro' => true,
            'buyer_full_name' => 'Marie-Claire Payet', 'buyer_phone' => '0692123456',
            'shipping_address_line1' => '3 chemin des Lilas', 'shipping_postal_code' => '97400', 'shipping_city' => 'Saint-Denis', 'shipping_country' => 'France',
        ]);
    }

    private function requetesShopify(string $operation): int
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'myshopify.com') && str_contains($r->url(), 'graphql.json') && str_contains((string) ($r->data()['query'] ?? ''), $operation))->count();
    }

    // --- A. Connexion ---------------------------------------------------------------

    public function test_connexion_valide_secret_et_jeton_chiffres_jamais_affiches_ni_journalises(): void
    {
        $this->actingAs($this->pro)->get(route('account.pro.shopify'))->assertOk()
            ->assertSee('Développer des applications', false)->assertSee('Dev Dashboard')->assertSee('Release')
            ->assertSee('read_orders')->assertSee('write_orders')->assertSee('Client secret')->assertSee('Connecter');

        $this->actingAs($this->pro)->post(route('account.pro.shopify.connecter'), [
            'domaine' => 'https://My-Foot-Run.myshopify.com/admin', 'client_id' => self::CLIENT_ID, 'client_secret' => self::SECRET,
        ])->assertRedirect(route('account.pro.shopify'))->assertSessionHas('status');

        $b = ShopifyBoutique::sole();
        $this->assertSame(self::DOMAINE, $b->domaine);
        $this->assertSame('My Foot Run', $b->nom_boutique);
        $this->assertSame('gid://shopify/Location/1', $b->location_id);
        $this->assertSame(self::SECRET, $b->client_secret, 'Déchiffré par le modèle.');
        $this->assertSame($this->jetonActif, $b->jeton, 'Jeton obtenu côté serveur et gardé.');
        $this->assertEqualsWithDelta(now()->addSeconds(86399)->timestamp, $b->jeton_expire_at->timestamp, 5);
        $brut = (array) DB::table('shopify_boutiques')->first();
        $this->assertStringNotContainsString(self::SECRET, json_encode($brut), 'Secret chiffré en base.');
        $this->assertStringNotContainsString($this->jetonActif, json_encode($brut), 'Jeton chiffré en base.');
        $this->assertArrayNotHasKey('client_secret', $b->toArray());
        $this->assertArrayNotHasKey('jeton', $b->toArray());
        Http::assertSent(fn (Request $r) => $r->url() === 'https://' . self::DOMAINE . '/admin/oauth/access_token'
            && $r['grant_type'] === 'client_credentials' && $r['client_id'] === self::CLIENT_ID && ! isset($r['scope']));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://' . self::DOMAINE . '/admin/api/2026-10/graphql.json'
            && $r->header('X-Shopify-Access-Token')[0] === $this->jetonActif);
        // Le secret ne part jamais vers l'API GraphQL.
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'graphql.json') && str_contains($r->body(), self::SECRET));

        $page = $this->actingAs($this->pro)->get(route('account.pro.shopify'))->assertOk()
            ->assertSee('•••• connectée le', false)->assertSee('Importer mes produits')->assertSee('Déconnecter');
        foreach ([self::SECRET, $this->jetonActif] as $sensible) {
            $this->assertStringNotContainsString($sensible, $page->getContent());
            $this->assertStringNotContainsString($sensible, implode("\n", $this->journal), 'Jamais dans les journaux.');
        }

        $this->actingAs($this->pro)->delete(route('account.pro.shopify.deconnecter'))->assertRedirect();
        $this->assertSame(0, ShopifyBoutique::count());
    }

    public function test_connexion_refusee_identifiants_organisation_ou_domaine(): void
    {
        $this->actingAs($this->pro)->from(route('account.pro.shopify'))->post(route('account.pro.shopify.connecter'), [
            'domaine' => self::DOMAINE, 'client_id' => self::CLIENT_ID, 'client_secret' => 'faux-secret-mauvais_secret_000000000000',
        ])->assertRedirect(route('account.pro.shopify'))
            ->assertSessionHasErrors(['client_secret' => 'Identifiant client ou secret refusé par Shopify. Copiez-les à nouveau depuis « Paramètres » de l’app Swap’Îles dans le Dev Dashboard.']);
        $this->assertSame(0, ShopifyBoutique::count());
        $this->assertNull(session()->getOldInput('client_secret'), 'Le secret n’est jamais remis en session.');
        $this->assertSame(self::CLIENT_ID, session()->getOldInput('client_id'));
        $this->assertStringNotContainsString('faux-secret-mauvais', implode("\n", $this->journal));

        // Boutique d'une autre organisation que l'app.
        $this->actingAs($this->pro)->post(route('account.pro.shopify.connecter'), [
            'domaine' => 'autre-boutique.myshopify.com', 'client_id' => self::CLIENT_ID, 'client_secret' => self::SECRET,
        ])->assertSessionHasErrors(['client_secret' => \App\Services\ShopifyException::libelle('boutique_hors_organisation')]);
        $this->assertStringContainsString('même organisation', \App\Services\ShopifyException::libelle('boutique_hors_organisation'));
        $this->assertSame(0, ShopifyBoutique::count());

        $this->actingAs($this->pro)->post(route('account.pro.shopify.connecter'), ['domaine' => 'myfootrun.com', 'client_id' => self::CLIENT_ID, 'client_secret' => self::SECRET])
            ->assertSessionHasErrors('domaine');
        $this->assertSame(0, $this->requetesShopify('Verification'), 'Aucun jeton obtenu : aucune requête GraphQL.');
    }

    public function test_jeton_renouvele_avant_expiration_et_une_fois_sur_refus(): void
    {
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $this->assertSame(1, $this->jetonsEmis, 'Premier appel : un jeton est demandé.');
        ShopifyCatalogue::synchroniser($b->fresh());
        $this->assertSame(1, $this->jetonsEmis, 'Jeton encore valable : réutilisé.');

        // Moins d'une heure avant l'expiration : renouvelé.
        $b->refresh()->forceFill(['jeton_expire_at' => now()->addMinutes(50)])->save();
        ShopifyCatalogue::synchroniser($b->fresh());
        $this->assertSame(2, $this->jetonsEmis);

        // Jeton révoqué côté Shopify (401) : un seul renouvellement, puis la requête passe.
        $this->jetonActif = 'jeton-revoque';
        $this->assertNull(ShopifyCatalogue::synchroniser($b->fresh())['erreur']);
        $this->assertSame(3, $this->jetonsEmis);
        $this->assertSame($this->jetonActif, $b->fresh()->jeton);

        // Secret changé dans le Dev Dashboard : erreur claire, pas de boucle.
        $b->refresh()->forceFill(['client_secret' => 'faux-secret-ancien_secret_0000000000000000', 'jeton_expire_at' => now()->subMinute()])->save();
        $this->assertSame('identifiants_invalides', ShopifyCatalogue::synchroniser($b->fresh())['erreur']);
        $this->assertSame(3, $this->jetonsEmis);
    }

    public function test_espace_shopify_reserve_aux_pros(): void
    {
        $this->get(route('account.pro.shopify'))->assertRedirect(route('login'));
        $particulier = $this->membre('Particulier');
        $this->actingAs($particulier)->get(route('account.pro.shopify'))->assertNotFound();
        $this->actingAs($particulier)->post(route('account.pro.shopify.connecter'), ['domaine' => self::DOMAINE, 'client_id' => self::CLIENT_ID, 'client_secret' => self::SECRET])->assertNotFound();
        $this->actingAs($particulier)->post(route('account.pro.shopify.importer'))->assertNotFound();
        $this->assertSame(0, ShopifyBoutique::count());
        $this->actingAs($this->pro)->get(route('account.pro.ventes'))->assertOk()->assertSee('Shopify');
    }

    // --- B. Import ------------------------------------------------------------------

    public function test_import_une_annonce_par_variante_en_stock_sans_sku(): void
    {
        $b = $this->connecter();
        $this->actingAs($this->pro)->post(route('account.pro.shopify.importer'))->assertRedirect();

        // 41 (2 en stock) et 43 (stock non suivi) ; 42 à 0 : rien.
        $this->assertSame(2, Listing::whereNotNull('shopify_variant_id')->count());
        $l = $this->annonce(self::V41);
        $this->assertSame('Basket running Pegasus – Pointure 41', $l->title);
        $this->assertSame('Amorti réactif pour vos sorties.', $l->description);
        $this->assertSame(90, (int) $l->price);
        $this->assertSame('Nike', $l->marque);
        $this->assertSame('41', $l->taille);
        $this->assertSame('Neuf avec étiquette', $l->etat);
        $this->assertSame('La Réunion', $l->territoire);
        $this->assertSame(['homme', 'chaussures-homme', 'baskets'], [$l->category_level1, $l->category_level2, $l->category_level3]);
        $this->assertTrue($l->requires_online_payment);
        $this->assertFalse($l->allows_hand_delivery);
        $this->assertSame('gid://shopify/Product/7', $l->shopify_product_id);
        $this->assertSame('gid://shopify/InventoryItem/141', $l->shopify_inventory_item_id);
        // Photo de la variante d'abord, puis celles du produit (sans doublon, vidéo ignorée).
        $this->assertSame(3, $l->images()->count());
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://cdn.shopify.com/p/v41.jpg?v=2&width=1600'));
        foreach ($l->images as $img) {
            $this->assertStringStartsWith('/storage/listings/' . $l->id . '/', $img->url);
            Storage::disk('public')->assertExists(substr($img->url, strlen('/storage/')));
        }
        $this->assertNull(Listing::where('shopify_variant_id', self::V42)->first());

        $b->refresh();
        $this->assertNotNull($b->derniere_synchro_at);
        $this->assertSame(2, $b->dernier_rapport['crees']);

        // Nouvelle synchro : pas de doublon.
        ShopifyCatalogue::synchroniser($b);
        $this->assertSame(2, Listing::whereNotNull('shopify_variant_id')->count());
        $this->actingAs($this->pro)->get(route('account.pro.shopify'))->assertSee('<strong>0</strong> créée(s)', false);
    }

    public function test_stock_a_zero_masque_puis_retour_du_stock_et_prix_mis_a_jour(): void
    {
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $l = $this->annonce(self::V41);

        $this->stocks[self::V41] = 0;
        $r = ShopifyCatalogue::synchroniser($b);
        $this->assertSame(1, $r['masquees']);
        $this->assertSame('closed', $l->fresh()->status);
        $this->assertNotNull($l->fresh()->shopify_masquee_at);

        // Le stock revient, le prix et le titre ont changé : la même annonce revient.
        $this->stocks[self::V41] = 3;
        $this->produits[0]['variants'][0]['price'] = '79.00';
        $this->produits[0]['title'] = 'Basket running Pegasus 41';
        ShopifyCatalogue::synchroniser($b);
        $l->refresh();
        $this->assertSame('published', $l->status);
        $this->assertNull($l->shopify_masquee_at);
        $this->assertSame(79, (int) $l->price);
        $this->assertSame(1, Listing::where('shopify_variant_id', self::V41)->count());

        // Mise à jour de prix sur une annonce en ligne.
        $this->produits[0]['variants'][0]['price'] = '75.00';
        $r = ShopifyCatalogue::synchroniser($b);
        $this->assertSame(75, (int) $l->fresh()->price);
        $this->assertGreaterThanOrEqual(1, $r['mises_a_jour']);
    }

    public function test_produit_archive_ou_supprime_masque_et_annonces_hors_shopify_intactes(): void
    {
        $b = $this->connecter();
        $perso = Listing::create(['user_id' => $this->pro->id, 'title' => 'Chaussettes de sport', 'description' => 'Paire de chaussettes.', 'price' => 8,
            'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion']);
        ShopifyCatalogue::synchroniser($b);

        $this->produits[0]['status'] = 'ARCHIVED';
        ShopifyCatalogue::synchroniser($b);
        $this->assertSame(0, Listing::whereNotNull('shopify_variant_id')->where('status', 'published')->count());
        $this->assertSame('published', $perso->fresh()->status, 'Annonce sans lien Shopify : jamais touchée.');
        $this->assertSame(8, (int) $perso->fresh()->price);

        // Shopify en panne pendant la synchro : rien n'est masqué ni créé, erreur notée.
        $this->produits[0]['status'] = 'ACTIVE';
        $this->panne = true;
        $r = ShopifyCatalogue::synchroniser($b);
        $this->assertSame('reseau', $r['erreur']);
        $this->assertSame('reseau', $b->fresh()->derniere_erreur);
        $this->assertSame('published', $perso->fresh()->status);
    }

    // --- C. Commandes ---------------------------------------------------------------

    public function test_vente_payee_cree_la_commande_sans_doublon_puis_remet_en_vente(): void
    {
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $l = $this->annonce(self::V41);
        $t = $this->vente($l);

        $this->assertTrue(TransactionPayment::markPaidOnce($t));
        $this->assertFalse(TransactionPayment::markPaidOnce($t), 'Double événement « payé » : no-op.');
        \App\Jobs\EnvoyerCommandeShopify::dispatchSync($t->id);

        $this->assertCount(1, $this->commandes, 'Jamais deux commandes pour une vente.');
        $c = $this->commandes[0];
        $this->assertSame([['variantId' => self::V41, 'quantity' => 1, 'priceSet' => ['shopMoney' => ['amount' => '90.00', 'currencyCode' => 'EUR']]]], $c['order']['lineItems']);
        $this->assertSame('PAID', $c['order']['financialStatus']);
        $this->assertSame("Swap'Îles", $c['order']['transactions'][0]['gateway']);
        $this->assertSame('95.00', $c['order']['transactions'][0]['amountSet']['shopMoney']['amount']);
        $this->assertSame('5.00', $c['order']['shippingLines'][0]['priceSet']['shopMoney']['amount']);
        $this->assertSame(["Swap'Îles", 'swapiles-' . $t->id], $c['order']['tags']);
        $this->assertSame("Vente Swap'Îles n°" . $t->id, $c['order']['note']);
        $this->assertSame(['firstName' => 'Marie-Claire', 'lastName' => 'Payet', 'address1' => '3 chemin des Lilas', 'zip' => '97400',
            'city' => 'Saint-Denis', 'countryCode' => 'RE', 'phone' => '0692123456'], $c['order']['shippingAddress']);
        $this->assertArrayNotHasKey('email', $c['order'], 'E-mail de l’acheteur non transmis.');
        $this->assertSame(['inventoryBehaviour' => 'DECREMENT_OBEYING_POLICY', 'sendReceipt' => false, 'sendFulfillmentReceipt' => false], $c['options']);

        $t->refresh();
        $this->assertSame('gid://shopify/Order/1001', $t->shopify_order_id);
        $this->assertSame('envoyee', $t->shopify_statut);

        // Il restait 2 paires : la vente en laisse 1, une nouvelle annonce est en ligne (mêmes photos, copiées).
        $this->assertSame('sold', $l->fresh()->status);
        $suivante = $this->annonce(self::V41);
        $this->assertNotSame($l->id, $suivante->id);
        $this->assertSame($l->title, $suivante->title);
        $this->assertSame(3, $suivante->images()->count());
        $this->assertNotEquals($l->images()->pluck('url')->all(), $suivante->images()->pluck('url')->all());

        // Dernière paire vendue : stock à 0, pas de nouvelle annonce ; la synchro n'en recrée pas.
        $t2 = $this->vente($suivante);
        TransactionPayment::markPaidOnce($t2);
        $this->assertSame(0, $this->stocks[self::V41]);
        ShopifyCatalogue::synchroniser($b);
        $this->assertSame(0, Listing::where('shopify_variant_id', self::V41)->where('status', 'published')->count());
        $this->assertCount(2, $this->commandes);
    }

    public function test_commande_deja_presente_dans_shopify_pas_recreee(): void
    {
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $t = $this->vente($this->annonce(self::V41));
        $this->existantes['tag:swapiles-' . $t->id] = 'gid://shopify/Order/555';

        TransactionPayment::markPaidOnce($t);
        $this->assertCount(0, $this->commandes);
        $this->assertSame('gid://shopify/Order/555', $t->fresh()->shopify_order_id);
    }

    public function test_synchro_ne_recree_pas_tant_que_la_vente_n_est_pas_dans_shopify(): void
    {
        $b = $this->connecter();
        $this->stocks[self::V41] = 1;
        ShopifyCatalogue::synchroniser($b);
        $this->panneCommande = true;
        $t = $this->vente($this->annonce(self::V41));
        TransactionPayment::markPaidOnce($t);

        $this->assertSame('erreur', $t->fresh()->shopify_statut);
        $this->assertSame('serveur', $t->fresh()->shopify_erreur);
        // Shopify affiche encore 1 en stock, mais cette paire est vendue ici.
        ShopifyCatalogue::synchroniser($b);
        $this->assertSame(0, Listing::where('shopify_variant_id', self::V41)->where('status', 'published')->count());

        // Bouton « Renvoyer vers Shopify » du pro.
        $this->actingAs($this->pro)->get(route('account.transactions.show', $t))->assertSee('Renvoyer vers Shopify');
        $this->actingAs($this->membre('Autre'))->post(route('account.pro.shopify.renvoyer', $t))->assertNotFound();
        $this->panneCommande = false;
        $this->actingAs($this->pro)->post(route('account.pro.shopify.renvoyer', $t))->assertRedirect();
        $this->assertSame('envoyee', $t->fresh()->shopify_statut);
        $this->assertCount(1, $this->commandes);
    }

    public function test_lot_une_commande_par_vente(): void
    {
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $lot = \App\Models\Lot::create(['buyer_id' => $this->membre('Marie')->id, 'seller_id' => $this->pro->id, 'nb_articles' => 2]);
        $a = $this->vente($this->annonce(self::V41), ['lot_id' => $lot->id]);
        $c = $this->vente($this->annonce(self::V43), ['lot_id' => $lot->id, 'shipping_fee' => 0, 'amount' => 99.00]);

        TransactionPayment::marquerPaye($a->transactionsDuLot());
        TransactionPayment::marquerPaye($a->transactionsDuLot());

        $this->assertCount(2, $this->commandes);
        $this->assertSame([self::V41, self::V43], array_map(fn ($c) => $c['order']['lineItems'][0]['variantId'], $this->commandes));
        $this->assertArrayHasKey('shippingLines', $this->commandes[0]['order'], 'La livraison est portée par la vente qui la facture.');
        $this->assertArrayNotHasKey('shippingLines', $this->commandes[1]['order']);
        $this->assertSame('envoyee', $c->fresh()->shopify_statut);
    }

    public function test_remboursement_annule_la_commande_et_rend_le_stock(): void
    {
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $t = $this->vente($this->annonce(self::V41));
        TransactionPayment::markPaidOnce($t);

        $t->refresh()->update(['status' => 'refunded']);

        $this->assertCount(1, $this->annulations);
        $a = $this->annulations[0];
        $this->assertSame('gid://shopify/Order/1001', $a['orderId']);
        $this->assertStringContainsString('restock: true', $a['query']);
        $this->assertStringContainsString('refundMethod: { originalPaymentMethodsRefund: false }', $a['query'], 'Pas de remboursement Shopify (argument « refund » obsolète non utilisé).');
        $this->assertDoesNotMatchRegularExpression('/[(,]\s*refund:/', $a['query']);
        $this->assertStringContainsString('notifyCustomer: false', $a['query']);
        $this->assertStringContainsString('reason: OTHER', $a['query']);
        $this->assertStringContainsString('n°' . $t->id, $a['staffNote']);
        $this->assertSame('annulee', $t->fresh()->shopify_statut);

        // Remboursement via le webhook Stripe (mise à jour groupée) : pas de 2e annulation.
        $t->refresh()->update(['status' => 'cancelled']);
        $this->assertCount(1, $this->annulations);
    }

    // --- D. Stock au moment d'acheter -----------------------------------------------

    public function test_paiement_refuse_si_vendu_en_boutique_et_autorise_si_shopify_injoignable(): void
    {
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $l = $this->annonce(self::V41);
        $acheteur = $this->membre('Marie');

        // Vendue en magasin entre-temps.
        $this->stocks[self::V41] = 0;
        $this->actingAs($acheteur)->get(route('checkout.show', $l))
            ->assertRedirect(route('listings.show', $l))->assertSessionHas('status', ShopifyStock::MESSAGE);
        $this->assertSame('closed', $l->fresh()->status, 'Annonce masquée.');

        // Shopify ne répond pas : la vente n'est pas bloquée.
        $l2 = $this->annonce(self::V43);
        $this->panne = true;
        $this->assertTrue(ShopifyStock::disponible($l2));
        $this->assertStringContainsString('reseau', implode("\n", $this->journal));
        $this->assertSame('published', $l2->fresh()->status);

        // Réponse gardée 30 s : un seul appel pour plusieurs acheteurs.
        $this->panne = false;
        $this->stocks[self::V43] = 4;
        $avant = $this->requetesShopify('query Stock');
        ShopifyStock::disponible($l2);
        ShopifyStock::disponible($l2);
        $this->assertSame($avant + 1, $this->requetesShopify('query Stock'));
    }

    public function test_live_achat_en_un_geste_verifie_le_stock_et_commande_etiquetee_live(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:00:00'));
        config(['live.encheres_ouvert' => true, 'live.ouvert_a_tous' => true]);
        $this->app->instance(\App\Services\StripePaymentIntentService::class, new class extends \App\Services\StripePaymentIntentService
        {
            public function debiterHorsSession(int $amountCents, string $customerId, string $paymentMethodId, array $metadata, ?string $email = null): array
            {
                return ['ok' => true, 'pi' => 'pi_live', 'raison' => null];
            }
        });
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $l41 = $this->annonce(self::V41);
        $l43 = $this->annonce(self::V43);
        $live = LiveSession::create(['user_id' => $this->pro->id, 'titre' => 'Nouveautés running', 'statut' => 'en_direct', 'demarre_at' => now(),
            'remise_livraison' => true, 'remise_livraison_prix' => 5]);
        foreach ([$l41, $l43] as $i => $l) {
            $live->articles()->attach($l->id, ['ordre' => $i, 'visible' => true, 'mode' => 'fixe']);
        }
        $kevin = $this->membre('Kevin', ['encheres_conditions_at' => now(), 'stripe_customer_id' => 'cus_k', 'encheres_carte_pm' => 'pm_k', 'encheres_carte_libelle' => 'Visa ••4242']);
        $this->assertNull(LiveRemise::choisir($live, $kevin, ['mode' => 'livraison', 'nom' => 'Kevin Hoarau', 'telephone' => '0693000000',
            'adresse' => '5 rue des Bougainvilliers', 'code_postal' => '97410', 'ville' => 'Saint-Pierre']));

        // La 41 vient de partir en boutique.
        $this->stocks[self::V41] = 0;
        $this->actingAs($kevin)->postJson(route('live.achat.carte', [$live, $l41]))->assertStatus(409)
            ->assertJsonPath('message', 'Cet article vient d’être vendu en boutique 😔');
        $this->assertSame('closed', $l41->fresh()->status);
        $this->assertSame(0, Transaction::count());

        // La 43 est disponible : achat, puis paiement du panier à la fin du live.
        $this->actingAs($kevin)->postJson(route('live.achat.carte', [$live, $l43]))->assertOk()->assertJsonPath('ok', true);
        \App\Support\AchatCarteLive::payerFinDeLive($live);

        $t = Transaction::sole();
        $this->assertSame('paid', $t->status);
        $this->assertCount(1, $this->commandes);
        $o = $this->commandes[0]['order'];
        $this->assertSame(["Swap'Îles", 'Live', 'swapiles-' . $t->id], $o['tags']);
        $this->assertSame('90.00', $o['lineItems'][0]['priceSet']['shopMoney']['amount']);
        $this->assertSame('5.00', $o['shippingLines'][0]['priceSet']['shopMoney']['amount']);
        $this->assertSame('Saint-Pierre', $o['shippingAddress']['city']);
        Carbon::setTestNow();
    }

    public function test_enchere_refusee_au_lancement_si_plus_de_stock(): void
    {
        config(['live.encheres_ouvert' => true, 'live.ouvert_a_tous' => true]);
        $this->pro->forceFill(['live_autorise' => true])->save();
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $l = $this->annonce(self::V41);
        $live = LiveSession::create(['user_id' => $this->pro->id, 'titre' => 'Enchères', 'statut' => 'en_direct', 'demarre_at' => now()]);
        $live->articles()->attach($l->id, ['ordre' => 0, 'visible' => true, 'mode' => 'enchere']);
        $this->stocks[self::V41] = 0;

        try {
            \App\Support\LiveEncheres::lancer($live, $l, 1000, 100, 30);
            $this->fail('Enchère lancée sans stock.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
            $this->assertSame(ShopifyStock::MESSAGE, $e->getMessage());
        }
    }

    // --- E. Admin -------------------------------------------------------------------

    public function test_admin_voit_les_boutiques_sans_jeton_et_peut_renvoyer(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'cabinet@taochyconsulting.fr', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $b = $this->connecter();
        ShopifyCatalogue::synchroniser($b);
        $this->panneCommande = true;
        $t = $this->vente($this->annonce(self::V41));
        TransactionPayment::markPaidOnce($t);

        $page = $this->actingAs($admin)->get('/admin/boutiques-shopify')->assertOk()
            ->assertSee('My Foot Run')->assertSee(self::DOMAINE)->assertSee('1 vente(s) non envoyée(s)', false);
        $this->assertStringNotContainsString(self::SECRET, $page->getContent());
        $this->assertStringNotContainsString((string) $this->jetonActif, $page->getContent());
        $this->actingAs($admin)->get('/admin/transactions/' . $t->id)->assertOk()->assertSee('Renvoyer vers Shopify')->assertSee('Non créée (erreur)');
        $this->assertNotSame(200, $this->actingAs($this->pro)->get('/admin/boutiques-shopify')->getStatusCode(), 'Réservé à l’admin.');
    }

    // --- Vendeurs sans Shopify ------------------------------------------------------

    public function test_vendeur_sans_boutique_connectee_non_concerne(): void
    {
        $vendeuse = $this->membre('Mélissa');
        $l = Listing::create(['user_id' => $vendeuse->id, 'title' => 'Robe fleurie', 'description' => 'Robe portée deux fois.', 'price' => 20,
            'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion']);
        $l->forceFill(['requires_online_payment' => true])->save();
        // Même une annonce portant un identifiant Shopify : sans boutique connectée, rien ne part.
        $orpheline = Listing::create(['user_id' => $this->pro->id, 'title' => 'Ancienne basket', 'description' => 'Ancienne annonce importée.', 'price' => 50,
            'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion']);
        $orpheline->forceFill(['shopify_variant_id' => self::V41, 'requires_online_payment' => true])->save();

        $this->actingAs($this->membre('Marie'))->get(route('checkout.show', $l))->assertOk();
        $this->assertTrue(ShopifyStock::disponible($orpheline));
        $t = $this->vente($l, ['vendeur_pro' => false]);
        $t2 = $this->vente($orpheline);
        TransactionPayment::markPaidOnce($t);
        TransactionPayment::markPaidOnce($t2);
        $t->refresh()->update(['status' => 'refunded']);
        ShopifyCatalogue::synchroniserTout();

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'myshopify.com'));
        $this->assertNull($t->fresh()->shopify_statut);
        $this->assertNull($t2->fresh()->shopify_statut);
    }
}
