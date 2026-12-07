<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\RelaisProspect;
use App\Models\RelayPoint;
use App\Models\RelayPointRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Prospection des points relais : repère les commerces de chaque île sur
 * OpenStreetMap (carte libre, réutilisation autorisée), cherche l'adresse
 * e-mail publiée sur le site du commerce, puis envoie un mail de présentation
 * depuis l'admin. Prospection B2B : chaque mail porte un lien pour ne plus
 * être contacté, et on n'écrit jamais deux fois sans réponse.
 */
class ProspectionRelais
{
    /** Code ISO de chaque île dans OpenStreetMap. */
    public const ILES = [
        'La Réunion' => 'RE',
        'Guadeloupe' => 'GP',
        'Martinique' => 'MQ',
        'Guyane' => 'GF',
        'Mayotte' => 'YT',
    ];

    /**
     * Cadre de chaque île sur la carte (sud, ouest, nord, est). Une recherche
     * dans un cadre est bien plus légère pour les serveurs de la carte qu'une
     * recherche « dans la région », qui échouait souvent (délai dépassé).
     */
    private const CADRES = [
        'RE' => [-21.40, 55.20, -20.85, 55.85],
        'GP' => [15.80, -61.85, 16.55, -60.95],
        'MQ' => [14.38, -61.25, 14.90, -60.80],
        'GF' => [2.10, -54.65, 5.80, -51.60],
        'YT' => [-13.05, 44.95, -12.60, 45.35],
    ];

    /** Serveurs publics de la carte, essayés dans l'ordre (ils tombent parfois en panne). */
    public const SERVEURS_CARTE = [
        'https://overpass-api.de/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
        'https://maps.mail.ru/osm/tools/overpass/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
    ];

    /** Types de commerces qui font de bons points relais (tag OSM => libellé). */
    public const TYPES = [
        'convenience' => 'Supérette / épicerie',
        'supermarket' => 'Supermarché',
        'tobacco' => 'Tabac',
        'newsagent' => 'Presse',
        'kiosk' => 'Kiosque',
        'dry_cleaning' => 'Pressing',
        'laundry' => 'Laverie',
        'mobile_phone' => 'Téléphonie',
        'computer' => 'Informatique',
        'electronics' => 'Électronique',
        'copyshop' => 'Reprographie',
        'florist' => 'Fleuriste',
        'books' => 'Librairie',
        'stationery' => 'Papeterie',
        'gift' => 'Cadeaux',
        'variety_store' => 'Bazar',
        'general' => 'Commerce général',
        'second_hand' => 'Dépôt-vente',
        'charity' => 'Boutique solidaire',
        'toys' => 'Jouets',
        'baby_goods' => 'Puériculture',
        'pet' => 'Animalerie',
        'hardware' => 'Quincaillerie',
        'clothes' => 'Vêtements',
        'shoes' => 'Chaussures',
        'bakery' => 'Boulangerie',
        // Commerces de proximité ajoutés pour élargir la liste (ouverts toute la journée, comptoir).
        'shoe_repair' => 'Cordonnerie',
        'tailor' => 'Retouches',
        'hairdresser' => 'Coiffeur',
        'beauty' => 'Institut de beauté',
        'cosmetics' => 'Cosmétiques',
        'optician' => 'Opticien',
        'jewelry' => 'Bijouterie',
        'sports' => 'Sport',
        'bicycle' => 'Vélos',
        'photo' => 'Photo',
        'music' => 'Musique',
        'garden_centre' => 'Jardinerie',
        'car_parts' => 'Pièces auto',
        'houseware' => 'Équipement maison',
        'bag' => 'Maroquinerie',
        'fuel' => 'Station-service',
    ];

    /** Envois par jour au plus (commun à toute la prospection, voir Agent\Prospection). */
    public static function plafondJour(): int
    {
        return \App\Support\Agent\Prospection::plafondJour();
    }

    /** Mails de prospection du jour, toutes prospections confondues (plafond commun). */
    public static function envoyesAujourdhui(): int
    {
        return \App\Support\Agent\Prospection::envoyesAujourdhui();
    }

    /**
     * Récupère les commerces d'une île sur OpenStreetMap et les ajoute
     * (sans doublon, sans toucher au suivi des commerces déjà connus).
     *
     * @return array{trouves:int,nouveaux:int}
     */
    public static function importer(string $ile): array
    {
        $code = self::ILES[$ile] ?? null;
        if (! $code) {
            return ['trouves' => 0, 'nouveaux' => 0];
        }

        $shops = implode('|', array_keys(array_diff_key(self::TYPES, ['fuel' => true])));
        $cadre = implode(',', self::CADRES[$code]);
        $requete = '[out:json][timeout:90];'
            . '(nwr["shop"~"^(' . $shops . ')$"]["name"](' . $cadre . ');nwr["amenity"="fuel"]["name"](' . $cadre . '););'
            . 'out center tags;';

        $elements = null;
        $problemes = [];
        // Deux tours : un serveur saturé (429, 504) répond souvent quelques secondes plus tard.
        foreach ([1, 2] as $tour) {
            foreach (self::SERVEURS_CARTE as $serveur) {
                try {
                    $reponse = Http::timeout(120)->withHeaders(['User-Agent' => 'Swapiles/1.0 (+https://swapiles.com)'])
                        ->asForm()->post($serveur, ['data' => $requete]);
                    if ($reponse->successful() && is_array($reponse->json('elements'))) {
                        $elements = $reponse->json('elements');
                        break 2;
                    }
                    $problemes[] = parse_url($serveur, PHP_URL_HOST) . ' ' . ($reponse->successful() ? 'en panne' : 'HTTP ' . $reponse->status());
                } catch (Throwable $e) {
                    $problemes[] = parse_url($serveur, PHP_URL_HOST) . ' ' . Str::limit($e->getMessage(), 60);
                }
            }
            if ($tour === 1 && ! app()->runningUnitTests()) {
                sleep(10);
            }
        }
        if (! is_array($elements)) {
            throw new \RuntimeException('OpenStreetMap ne répond pas (' . implode(' ; ', array_unique($problemes)) . ').');
        }

        $relaisExistants = RelayPoint::query()->pluck('name')->map(fn ($n) => Str::lower(trim((string) $n)))->all();
        $nouveaux = 0;

        foreach ($elements as $el) {
            $t = $el['tags'] ?? [];
            $nom = trim((string) ($t['name'] ?? ''));
            // Le cadre de la Guyane déborde un peu sur les pays voisins.
            if ($nom === '' || (isset($t['addr:country']) && strtoupper((string) $t['addr:country']) !== 'FR' && strtoupper((string) $t['addr:country']) !== $code)) {
                continue;
            }

            $sourceId = 'osm:' . ($el['type'] ?? 'x') . '/' . ($el['id'] ?? 0);
            $type = isset($t['amenity']) && $t['amenity'] === 'fuel' ? 'fuel' : ($t['shop'] ?? null);
            $rue = trim(($t['addr:housenumber'] ?? '') . ' ' . ($t['addr:street'] ?? ''));

            $prospect = RelaisProspect::firstOrNew(['source_id' => $sourceId]);
            $nouveau = ! $prospect->exists;
            $prospect->fill([
                'nom' => Str::limit($nom, 157, '…'),
                'type' => $type,
                'adresse' => $rue !== '' ? Str::limit($rue, 250, '') : $prospect->adresse,
                'code_postal' => isset($t['addr:postcode']) ? Str::limit($t['addr:postcode'], 10, '') : $prospect->code_postal,
                'ville' => isset($t['addr:city']) ? Str::limit($t['addr:city'], 120, '') : $prospect->ville,
                'territoire' => $ile,
                'latitude' => $el['lat'] ?? ($el['center']['lat'] ?? null),
                'longitude' => $el['lon'] ?? ($el['center']['lon'] ?? null),
                // Plusieurs numéros possibles (« 0262… ; 0692… ») : on garde le premier.
                'telephone' => ($tel = $t['phone'] ?? $t['contact:phone'] ?? null) ? Str::limit(trim(preg_split('/[;,]/', $tel)[0]), 40, '') : $prospect->telephone,
                'site_web' => ($site = $t['website'] ?? $t['contact:website'] ?? null) ? Str::limit($site, 255, '') : $prospect->site_web,
                'horaires' => isset($t['opening_hours']) ? Str::limit($t['opening_hours'], 250, '') : $prospect->horaires,
            ]);
            // Un e-mail déjà trouvé ou corrigé à la main n'est pas écrasé.
            $email = self::emailValide($t['email'] ?? $t['contact:email'] ?? null);
            if ($email && blank($prospect->email)) {
                $prospect->email = $email;
            }
            if ($nouveau && in_array(Str::lower($nom), $relaisExistants, true)) {
                $prospect->statut = 'relais';
            }
            // Une fiche aux données inattendues ne doit pas arrêter toute l'île.
            try {
                $prospect->save();
                $nouveaux += $nouveau ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return ['trouves' => count($elements), 'nouveaux' => $nouveaux];
    }

    /**
     * Cherche l'e-mail publié sur le site des commerces qui n'en ont pas encore.
     *
     * @return int nombre d'e-mails trouvés
     */
    public static function chercherEmails(int $max = 150): int
    {
        $trouves = 0;
        $prospects = RelaisProspect::query()
            ->whereNull('email')->whereNotNull('site_web')->whereNull('email_cherche_at')
            ->where('statut', 'nouveau')
            ->limit($max)->get();

        foreach ($prospects as $p) {
            $email = self::emailDuSite((string) $p->site_web);
            $p->forceFill(['email_cherche_at' => now(), 'email' => $email ?? $p->email])->save();
            $trouves += $email ? 1 : 0;
        }

        return $trouves;
    }

    /** E-mail trouvé sur la page d'accueil du site, ou sur sa page contact. */
    public static function emailDuSite(string $site): ?string
    {
        $site = trim($site);
        if ($site === '') {
            return null;
        }
        if (! Str::startsWith($site, ['http://', 'https://'])) {
            $site = 'https://' . $site;
        }
        // Réseaux sociaux : pas d'adresse lisible sans compte.
        $hote = (string) parse_url($site, PHP_URL_HOST);
        if ($hote === '' || Str::contains($hote, ['facebook.', 'instagram.', 'fb.com', 'linktr.ee'])) {
            return null;
        }

        $base = rtrim(preg_replace('#^(https?://[^/]+).*$#', '$1', $site), '/');
        $pages = [$site, $base . '/contact', $base . '/nous-contacter', $base . '/contactez-nous', $base . '/mentions-legales'];
        foreach (array_unique($pages) as $page) {
            try {
                $html = Http::timeout(5)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; SwapilesBot/1.0; +https://swapiles.com)'])
                    ->get($page)->body();
            } catch (Throwable) {
                continue;
            }
            // Adresses masquées contre les robots : « nom [at] site [dot] re », « nom (arobase) site.re ».
            $html = html_entity_decode(rawurldecode(str_ireplace(['[at]', '(at)', ' arobase ', '(arobase)', '[arobase]'], '@', $html)));
            $html = preg_replace('/\s*[\[(]\s*(dot|point)\s*[\])]\s*/i', '.', $html);
            $html = preg_replace('/\s*@\s*/', '@', $html);
            if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $html, $m)) {
                foreach ($m[0] as $candidat) {
                    if ($email = self::emailValide($candidat)) {
                        return $email;
                    }
                }
            }
        }

        return null;
    }

    public static function emailValide(?string $email): ?string
    {
        $email = Str::lower(trim((string) $email, " \t\n\r\0\x0B.;,"));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        // Faux positifs fréquents : images, adresses d'exemple, prestataires du site.
        if (preg_match('/\.(png|jpe?g|gif|webp|svg)$/', $email)
            || Str::contains($email, ['example.', 'exemple.', 'domain.', 'sentry', 'wixpress', '@wix', 'godaddy', 'noreply', 'no-reply', 'u003e'])) {
            return null;
        }

        return $email;
    }

    /**
     * Demande par ville : annonces de la ville + demandes « un relais près de
     * chez moi ». Sert à contacter d'abord là où des ventes se perdent.
     *
     * @return array<string,int> ville normalisée (DomTomGeo::normalize) => poids
     */
    public static function demandeParVille(): array
    {
        $poids = [];
        $ajouter = function ($n, $ville, int $facteur) use (&$poids) {
            $cle = DomTomGeo::normalize((string) $ville);
            if ($cle !== '') {
                $poids[$cle] = ($poids[$cle] ?? 0) + $facteur * (int) $n;
            }
        };
        Listing::query()->where('status', 'published')->whereNotNull('pickup_city')
            ->selectRaw('pickup_city as v, COUNT(*) as n')->groupBy('v')->pluck('n', 'v')
            ->each(fn ($n, $v) => $ajouter($n, $v, 1));
        // Une demande explicite pèse comme 20 annonces.
        RelayPointRequest::query()->whereNotNull('city')
            ->selectRaw('city as v, COUNT(*) as n')->groupBy('v')->pluck('n', 'v')
            ->each(fn ($n, $v) => $ajouter($n, $v, 20));

        return $poids;
    }

    /**
     * Met à jour la colonne « demande » (tri dans l'admin, ordre des envois),
     * et donne une ville aux commerces sans adresse : la commune la plus proche.
     */
    public static function recalculerDemande(): void
    {
        $poids = self::demandeParVille();

        RelaisProspect::query()->select(['id', 'ville', 'territoire', 'latitude', 'longitude', 'demande'])
            ->chunkById(500, function ($prospects) use ($poids) {
                foreach ($prospects as $p) {
                    $maj = [];
                    if (blank($p->ville) && ($commune = DomTomGeo::communeProche($p->territoire, $p->latitude !== null ? (float) $p->latitude : null, $p->longitude !== null ? (float) $p->longitude : null))) {
                        $maj['ville'] = $p->ville = $commune;
                    }
                    $demande = $poids[DomTomGeo::normalize($p->ville)] ?? 0;
                    if ((int) $p->demande !== $demande) {
                        $maj['demande'] = $demande;
                    }
                    if ($maj) {
                        RelaisProspect::whereKey($p->id)->update($maj);
                    }
                }
            });
    }

    /** Envoie le mail de présentation. False si non contactable ou plafond du jour atteint. */
    public static function envoyer(RelaisProspect $p): bool
    {
        if (blank($p->email) || $p->statut !== 'nouveau' || self::envoyesAujourdhui() >= self::plafondJour()) {
            return false;
        }

        $donnees = [
            'p' => $p,
            'commission' => (float) config('pricing.relay_merchant_fee', 1.00),
            'garde' => (int) config('relais.delai_garde_jours', 10),
            'lienPartenaire' => route('relais.prospection.clic', $p->jeton),
            'lienDesinscription' => route('relais.prospection.desinscription', $p->jeton),
            'contact' => config('partenaires.contact'),
        ];

        \App\Support\Agent\Prospection::envoyer('emails.prospection-relais', $donnees, $p->email, $p->nom,
            'Devenir point relais Swap’Îles à ' . ($p->ville ?: $p->territoire) . ' : des clients en plus, sans investissement');

        $p->forceFill(['statut' => 'contacte', 'contacte_at' => now(), 'nb_envois' => $p->nb_envois + 1])->save();

        return true;
    }

    /** Erreur d'envoi lisible, sans adresse e-mail ni secret. */
    public static function erreurLisible(\Throwable $e): string
    {
        $m = preg_replace('/[^\s<>"\']+@[^\s<>"\']+/', '[adresse]', $e->getMessage());

        return mb_strimwidth(trim((string) $m), 0, 160, '…');
    }

    /**
     * Pourquoi l'envoi manuel n'a rien envoyé, en mots simples (admin).
     *
     * @param  array{cause?: ?string, erreurs?: int, erreur?: ?string}  $bilan
     */
    public static function raisonAucunEnvoi(array $bilan): string
    {
        $plafond = self::plafondJour();
        $deja = self::envoyesAujourdhui();
        if (($bilan['cause'] ?? null) === 'plafond' || $deja >= $plafond) {
            return "Plafond du jour atteint : {$deja} mail(s) de prospection déjà partis aujourd’hui sur {$plafond} autorisés "
                . '(commerces + collectivités + relances, envoyés aussi automatiquement dans la journée). Ça repart demain.';
        }
        if (($bilan['erreurs'] ?? 0) > 0) {
            return 'Le serveur d’e-mail a refusé ' . $bilan['erreurs'] . ' envoi(s)' . (filled($bilan['erreur'] ?? null) ? ' : « ' . $bilan['erreur'] . ' »' : '') . '.';
        }
        $total = RelaisProspect::count();
        $sansEmail = RelaisProspect::where('statut', 'nouveau')->where(fn ($q) => $q->whereNull('email')->orWhere('email', ''))->count();
        $dejaContactes = RelaisProspect::where('statut', '!=', 'nouveau')->count();

        return "Aucun commerce à contacter : il en faut un au suivi « À contacter » avec un e-mail. Sur {$total} commerce(s), "
            . "{$dejaContactes} ont déjà été contactés (ou ont un autre suivi) et {$sansEmail} n’ont pas d’e-mail. "
            . 'Lancez « Rechercher des commerces » pour en trouver de nouveaux.';
    }
}
