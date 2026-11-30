<?php

namespace App\Support\Shopify;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\ShopifyBoutique;
use App\Models\User;
use App\Services\ShopifyClient;
use App\Services\ShopifyException;
use App\Support\CategoryClassifier;
use App\Support\ComptePro;
use App\Support\Vacances;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Import du catalogue Shopify d'un pro.
 *
 * Swap'Îles n'a pas de quantité : une annonce = un article. Règle :
 *   - chaque variante ACTIVE avec du stock (> 0, ou stock non suivi) a
 *     EXACTEMENT UNE annonce publiée ;
 *   - quand l'annonce est vendue et qu'il reste du stock, une nouvelle annonce
 *     (copie, mêmes photos) est remise en ligne pour l'article suivant ;
 *   - stock à 0, produit archivé ou supprimé : l'annonce non vendue est
 *     masquée (statut « closed » + shopify_masquee_at), puis remise en ligne
 *     au retour du stock ;
 *   - prix, titre, marque, taille suivent Shopify sur les annonces non vendues.
 *
 * Le lien se fait par les identifiants Shopify (produit, variante, article de
 * stock), jamais par le SKU. Les annonces sans lien Shopify ne sont jamais touchées.
 */
class ShopifyCatalogue
{
    /** Statut d'une annonce masquée faute de stock (statut existant « Closed »). */
    public const STATUT_MASQUE = 'closed';

    /** Statuts « non vendue » choisis par le pro : on ne recrée pas d'annonce à côté. */
    private const STATUTS_EN_MAIN = ['published', 'draft', 'live', 'vacances'];

    /** Photos téléchargées pendant le produit en cours (une fois par URL). */
    private static array $photos = [];

    /** Synchronise toutes les boutiques connectées (tâche planifiée). */
    public static function synchroniserTout(): int
    {
        $n = 0;
        ShopifyBoutique::query()->with('user')->orderBy('id')->each(function (ShopifyBoutique $b) use (&$n) {
            if (ComptePro::estPro($b->user)) {
                self::synchroniser($b);
                $n++;
            }
        });

        return $n;
    }

    /**
     * @return array{crees:int, mises_a_jour:int, masquees:int, remises:int, variantes:int, erreur:?string}
     */
    public static function synchroniser(ShopifyBoutique $b): array
    {
        $pro = $b->user;
        $rapport = ['crees' => 0, 'mises_a_jour' => 0, 'masquees' => 0, 'remises' => 0, 'variantes' => 0, 'erreur' => null];
        if (! ComptePro::estPro($pro)) {
            return $rapport;
        }

        $vues = [];
        try {
            foreach (app(ShopifyClient::class)->produitsActifs($b) as $produit) {
                self::$photos = [];
                foreach ($produit['variants']['nodes'] ?? [] as $variante) {
                    if (blank($variante['id'] ?? null)) {
                        continue;
                    }
                    $vues[] = $variante['id'];
                    $rapport['variantes']++;
                    self::synchroniserVariante($pro, $produit, $variante, $rapport);
                }
            }
        } catch (ShopifyException $e) {
            // Liste incomplète : on ne masque rien d'après elle.
            Log::warning('Shopify : synchro interrompue', ['boutique_id' => $b->id, 'erreur' => $e->codeCourt]);
            $rapport['erreur'] = $e->codeCourt;
            $b->forceFill(['derniere_erreur' => $e->codeCourt, 'dernier_rapport' => $rapport])->save();

            return $rapport;
        } finally {
            self::$photos = [];
        }

        // Variantes disparues (produit archivé, supprimé, variante supprimée).
        Listing::query()
            ->where('user_id', $pro->id)
            ->whereNotNull('shopify_variant_id')
            ->whereNotIn('shopify_variant_id', $vues ?: ['-'])
            ->where('status', 'published')
            ->each(function (Listing $l) use (&$rapport) {
                self::masquer($l);
                $rapport['masquees']++;
            });

        $b->forceFill(['derniere_synchro_at' => now(), 'derniere_erreur' => null, 'dernier_rapport' => $rapport])->save();
        Log::info('Shopify : synchro terminée', ['boutique_id' => $b->id] + $rapport);

        return $rapport;
    }

    private static function synchroniserVariante(User $pro, array $produit, array $variante, array &$rapport): void
    {
        $suivi = (bool) ($variante['inventoryItem']['tracked'] ?? true);
        $disponible = ! $suivi || (int) ($variante['inventoryQuantity'] ?? 0) - self::ventesNonTransmises($pro->id, $variante['id']) > 0;
        $champs = self::champs($pro, $produit, $variante);

        $annonces = Listing::query()
            ->where('user_id', $pro->id)
            ->where('shopify_variant_id', $variante['id'])
            ->orderBy('id')
            ->get();
        $publiees = $annonces->where('status', 'published')->values();

        if (! $disponible || $champs === null) {
            foreach ($publiees as $l) {
                self::masquer($l);
                $rapport['masquees']++;
            }

            return;
        }

        // Une seule annonce publiée par variante : les doublons sont masqués.
        foreach ($publiees->slice(1) as $l) {
            self::masquer($l);
            $rapport['masquees']++;
        }

        $enMain = $annonces->whereIn('status', self::STATUTS_EN_MAIN)->first();
        if ($enMain) {
            if (in_array($enMain->status, ['published', 'vacances'], true) && self::mettreAJour($enMain, $champs)) {
                $rapport['mises_a_jour']++;
            }

            return;
        }

        $masquee = $annonces->where('status', self::STATUT_MASQUE)->whereNotNull('shopify_masquee_at')->sortByDesc('id')->first();
        if ($masquee) {
            $masquee->forceFill($champs + [
                'status' => self::statutEnLigne($pro),
                'shopify_masquee_at' => null,
            ])->save();
            $rapport['remises']++;

            return;
        }

        // Aucune annonce en vente : première importation, ou l'article précédent est vendu.
        $vendue = $annonces->where('status', 'sold')->sortByDesc('id')->first();
        self::creer($pro, $champs, $vendue, self::urlsPhotos($produit, $variante));
        $rapport['crees']++;
    }

    /**
     * Juste après une vente : s'il reste du stock dans Shopify (après la
     * commande), une nouvelle annonce est remise en ligne pour l'article suivant.
     */
    public static function relister(Listing $vendue): ?Listing
    {
        $vendue = $vendue->fresh();
        if (! $vendue || $vendue->status !== 'sold' || blank($vendue->shopify_variant_id)) {
            return null;
        }
        $b = ShopifyBoutique::pour($vendue->user);
        if (! $b) {
            return null;
        }

        $dejaEnVente = Listing::query()->where('user_id', $vendue->user_id)
            ->where('shopify_variant_id', $vendue->shopify_variant_id)
            ->whereIn('status', [...self::STATUTS_EN_MAIN, self::STATUT_MASQUE])
            ->exists();
        if ($dejaEnVente) {
            return null; // la prochaine synchro s'en occupe (remise en ligne ou masquage).
        }

        try {
            $stock = app(ShopifyClient::class)->stockVariante($b, $vendue->shopify_variant_id);
        } catch (ShopifyException $e) {
            Log::warning('Shopify : stock après vente illisible', ['listing_id' => $vendue->id, 'erreur' => $e->codeCourt]);

            return null; // la synchro des 15 minutes rattrapera.
        }
        if ($stock !== null && $stock <= 0) {
            return null;
        }

        $champs = $vendue->only(['title', 'description', 'price', 'marque', 'taille', 'category_level1', 'category_level2', 'category_level3',
            'shopify_product_id', 'shopify_variant_id', 'shopify_inventory_item_id']);

        return self::creer($vendue->user, $champs + self::champsFixes($vendue->user), $vendue, []);
    }

    /**
     * Ventes payées ici dont la commande n'est pas encore (ou pas pu être)
     * créée dans Shopify : leur stock n'y est pas encore décompté.
     */
    public static function ventesNonTransmises(int $vendeurId, string $variantId): int
    {
        return \App\Models\Transaction::query()
            ->where('seller_id', $vendeurId)
            ->whereIn('status', ['paid', 'completed'])
            ->whereNull('shopify_order_id')
            ->whereHas('listing', fn ($q) => $q->withTrashed()->where('shopify_variant_id', $variantId))
            ->count();
    }

    /** Masque une annonce Shopify non vendue (stock à 0). */
    public static function masquer(Listing $l): void
    {
        if ($l->status === 'sold' || blank($l->shopify_variant_id)) {
            return;
        }
        $l->forceFill(['status' => self::STATUT_MASQUE, 'shopify_masquee_at' => now()])->save();
    }

    // --- Construction des annonces ------------------------------------------------------

    /** Champs venant de Shopify ; null si la variante n'est pas vendable ici (prix nul). */
    private static function champs(User $pro, array $produit, array $variante): ?array
    {
        $prix = (int) round((float) ($variante['price'] ?? 0), 0, PHP_ROUND_HALF_UP);
        if ($prix < 1) {
            return null;
        }

        $taille = null;
        $libelleTaille = null;
        $autres = [];
        foreach ($variante['selectedOptions'] ?? [] as $opt) {
            $nom = Str::lower(Str::ascii((string) ($opt['name'] ?? '')));
            $valeur = trim((string) ($opt['value'] ?? ''));
            if ($valeur === '' || $valeur === 'Default Title') {
                continue;
            }
            if ($taille === null && preg_match('/taille|pointure|size|eu\b/', $nom)) {
                $taille = $valeur;
                $libelleTaille = str_contains($nom, 'pointure') ? 'Pointure' : 'Taille';

                continue;
            }
            $autres[] = $valeur;
        }

        $titreProduit = trim((string) ($produit['title'] ?? ''));
        $categorie = self::categorie($titreProduit . ' ' . ($produit['productType'] ?? ''), strip_tags((string) ($produit['descriptionHtml'] ?? '')), $libelleTaille === 'Pointure');
        if ($taille !== null && $libelleTaille === 'Taille' && str_contains((string) $categorie[1], 'chaussures')) {
            $libelleTaille = 'Pointure';
        }

        $morceaux = array_filter([$titreProduit, ...$autres, $taille !== null ? $libelleTaille . ' ' . $taille : null]);
        $titre = Str::limit(implode(' – ', $morceaux), 100, '…');

        $description = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />', '</li>'], ' ', (string) ($produit['descriptionHtml'] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if (mb_strlen($description) < 10) {
            $description = $titre . ' — article neuf, vendu par ' . ($pro->pro_raison_sociale ?: $pro->name) . '.';
        }

        return [
            'title' => $titre,
            'description' => Str::limit($description, 5000, '…'),
            'price' => $prix,
            'marque' => filled($produit['vendor'] ?? null) ? Str::limit((string) $produit['vendor'], 100, '') : null,
            'taille' => $taille !== null ? Str::limit($taille, 50, '') : null,
            'category_level1' => $categorie[0],
            'category_level2' => $categorie[1],
            'category_level3' => $categorie[2],
            'shopify_product_id' => (string) ($produit['id'] ?? ''),
            'shopify_variant_id' => (string) $variante['id'],
            'shopify_inventory_item_id' => $variante['inventoryItem']['id'] ?? null,
        ] + self::champsFixes($pro);
    }

    /** Neuf, paiement en ligne, livraison par le pro (pas de remise en main propre). */
    private static function champsFixes(User $pro): array
    {
        return [
            'etat' => 'Neuf avec étiquette',
            'territoire' => $pro->territoire ?: 'La Réunion',
            'listing_type' => 'achat',
            'currency' => 'EUR',
            'allows_offers' => false,
            'allows_exchange' => false,
            'requires_online_payment' => true,
            'allows_hand_delivery' => false,
            'pickup_enabled' => false,
            'allows_colissimo' => false,
            'shipping_enabled' => false,
            'shipping_price' => 0,
        ];
    }

    /** Met à jour une annonce non vendue d'après Shopify ; true si quelque chose a changé. */
    private static function mettreAJour(Listing $l, array $champs): bool
    {
        $suivis = ['title', 'description', 'price', 'marque', 'taille', 'shopify_product_id', 'shopify_inventory_item_id'];
        $l->fill(array_intersect_key($champs, array_flip($suivis)));
        if (! $l->isDirty()) {
            return false;
        }
        $l->save();

        return true;
    }

    private static function statutEnLigne(User $pro): string
    {
        return Vacances::enVacances($pro) ? Vacances::STATUT : 'published';
    }

    private static function creer(User $pro, array $champs, ?Listing $modele, array $urls): Listing
    {
        $l = new Listing;
        $l->forceFill($champs + [
            'user_id' => $pro->id,
            'status' => self::statutEnLigne($pro),
            'views_count' => 0,
        ])->save();

        $n = 0;
        if ($modele) {
            // Même photos que l'article vendu (copiées : chaque annonce garde ses fichiers).
            foreach ($modele->images()->get() as $img) {
                $url = self::copierPhoto($img->url, $l->id);
                if ($url) {
                    ListingImage::create(['listing_id' => $l->id, 'url' => $url, 'order' => $n++]);
                }
            }
        }
        if ($n === 0) {
            foreach ($urls as $source) {
                $url = self::telechargerPhoto($source, $l->id);
                if ($url) {
                    ListingImage::create(['listing_id' => $l->id, 'url' => $url, 'order' => $n++]);
                }
            }
        }

        return $l;
    }

    /** Photo de la variante d'abord, puis celles du produit, sans doublon, 8 au plus. */
    private static function urlsPhotos(array $produit, array $variante): array
    {
        // Seules les photos (MediaImage) ont une image : vidéos et modèles 3D sont ignorés.
        $urls = array_filter([
            ...array_map(fn ($n) => $n['image']['url'] ?? null, $variante['media']['nodes'] ?? []),
            ...array_map(fn ($n) => $n['image']['url'] ?? null, $produit['media']['nodes'] ?? []),
        ]);
        $uniques = [];
        foreach ($urls as $u) {
            $cle = strtok($u, '?');
            $uniques[$cle] ??= $u;
        }

        return array_slice(array_values($uniques), 0, max(1, (int) config('services.shopify.photos_max', 8)));
    }

    private static function telechargerPhoto(string $source, int $listingId): ?string
    {
        if (! str_starts_with($source, 'https://')) {
            return null;
        }
        if (! array_key_exists($source, self::$photos)) {
            self::$photos[$source] = null;
            try {
                // Le CDN Shopify redimensionne à la volée : inutile de stocker plus de 1600 px.
                $url = $source . (str_contains($source, '?') ? '&' : '?') . 'width=1600';
                $r = Http::timeout((int) config('services.shopify.timeout', 8))->get($url);
                $type = (string) $r->header('Content-Type');
                if ($r->successful() && str_starts_with($type, 'image/') && strlen($r->body()) > 0) {
                    self::$photos[$source] = [$r->body(), match (true) {
                        str_contains($type, 'png') => 'png',
                        str_contains($type, 'webp') => 'webp',
                        default => 'jpg',
                    }];
                }
            } catch (\Throwable $e) {
                Log::warning('Shopify : photo non téléchargée', ['listing_id' => $listingId, 'erreur' => class_basename($e)]);
            }
        }
        if (! self::$photos[$source]) {
            return null;
        }
        [$contenu, $ext] = self::$photos[$source];
        $chemin = 'listings/' . $listingId . '/' . Str::random(40) . '.' . $ext;
        Storage::disk('public')->put($chemin, $contenu);

        return '/storage/' . $chemin;
    }

    private static function copierPhoto(string $url, int $listingId): ?string
    {
        if (! str_starts_with($url, '/storage/')) {
            return $url;
        }
        $source = substr($url, strlen('/storage/'));
        $disque = Storage::disk('public');
        if (! $disque->exists($source)) {
            return null;
        }
        $chemin = 'listings/' . $listingId . '/' . Str::random(40) . '.' . (pathinfo($source, PATHINFO_EXTENSION) ?: 'jpg');
        $disque->copy($source, $chemin);

        return '/storage/' . $chemin;
    }

    /**
     * Rayon de l'annonce : le classement automatique du site d'abord, sinon
     * chaussures / vêtements selon le texte, femme / homme / enfant.
     *
     * @return array{0:string, 1:?string, 2:?string}
     */
    public static function categorie(string $titre, string $description, bool $pointure = false): array
    {
        $tmp = new Listing(['title' => $titre, 'description' => $description]);
        if ($place = CategoryClassifier::classer($tmp)) {
            return $place;
        }

        $t = ' ' . Str::lower(Str::ascii($titre)) . ' ';
        $chaussure = $pointure || preg_match('/chaussure|basket|sneaker|running|trail|sandale|\btong|claquette|savate|botte|crampon|spike|mocassin|escarpin|ballerine/', $t);
        $genre = match (true) {
            (bool) preg_match('/\b(enfant|enfants|junior|kids?|bebe|fille|garcon|gs|ps|td)\b/', $t) => 'enfant',
            (bool) preg_match('/\b(femme|femmes|woman|women|wmns|lady|w)\b/', $t) => 'femme',
            default => 'homme',
        };
        $sandale = (bool) preg_match('/sandale|\btong|claquette|savate/', $t);
        $botte = (bool) preg_match('/botte/', $t);

        if (! $chaussure) {
            return $genre === 'enfant' ? ['enfant', 'vetements-enfants', null] : [$genre, 'vetements', null];
        }

        return match ($genre) {
            'femme' => ['femme', 'chaussures', $sandale ? 'sandales' : ($botte ? 'bottes-bottines' : 'baskets')],
            'enfant' => ['enfant', 'chaussures-enfants', $sandale ? 'sandales' : 'baskets'],
            default => ['homme', 'chaussures-homme', $sandale ? 'savates-sandales' : ($botte ? 'bottes' : 'baskets')],
        };
    }
}
