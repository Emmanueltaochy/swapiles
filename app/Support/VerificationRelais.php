<?php

namespace App\Support;

use App\Models\CandidatureRelais;
use App\Models\RelayPoint;
use Illuminate\Support\Facades\Http;

/**
 * Vérification AUTOMATIQUE d'une candidature point relais.
 *
 * Chaque contrôle donne :
 *   ok = true  → ✅ conforme
 *   ok = false → ❌ non conforme (Emmanuel refuse ou demande une précision)
 *   ok = null  → ⚠️ à regarder (service injoignable, point relais très proche…)
 *
 * Le verdict résume le tout : « conforme » (tout est ✅), « a_regarder »
 * (au moins un ⚠️) ou « non_conforme » (au moins un ❌). Emmanuel n'a plus
 * qu'à lire ce résumé et cliquer « Valider ».
 */
class VerificationRelais
{
    public const VERDICTS = [
        'conforme' => '✅ Tout est conforme',
        'a_regarder' => '⚠️ À regarder',
        'non_conforme' => '❌ Non conforme',
    ];

    /** Préfixe de code postal de chaque île. */
    private const PREFIXES = [
        'La Réunion' => '974', 'Guadeloupe' => '971', 'Martinique' => '972', 'Guyane' => '973', 'Mayotte' => '976',
    ];

    public static function verifier(CandidatureRelais $c): CandidatureRelais
    {
        $controles = [
            'siret' => self::siret($c),
            'adresse' => self::adresse($c),
            'horaires' => self::horaires($c->horaires_semaine ?? []),
            'photos' => self::photos($c),
            'capacite' => self::capacite($c),
            'proximite' => self::proximite($c),
            'doublon' => self::doublon($c),
            'charte' => [
                'ok' => $c->charte_lue_at !== null,
                'titre' => 'Charte des points relais',
                'detail' => $c->charte_lue_at ? 'Lue et acceptée dans le formulaire.' : 'Pas cochée.',
            ],
        ];

        $verdict = collect($controles)->contains(fn ($r) => $r['ok'] === false) ? 'non_conforme'
            : (collect($controles)->contains(fn ($r) => $r['ok'] === null) ? 'a_regarder' : 'conforme');

        $c->forceFill(['verifications' => $controles, 'verdict' => $verdict, 'verifie_at' => now()])->save();

        return $c;
    }

    /** Clé de Luhn du SIRET (sauf La Poste, qui a sa propre règle). */
    public static function siretValide(string $siret): bool
    {
        if (! preg_match('/^\d{14}$/', $siret)) {
            return false;
        }
        if (str_starts_with($siret, '356000000')) {
            return array_sum(str_split($siret)) % 5 === 0;
        }
        $somme = 0;
        foreach (str_split(strrev($siret)) as $i => $chiffre) {
            $n = (int) $chiffre * ($i % 2 ? 2 : 1);
            $somme += $n > 9 ? $n - 9 : $n;
        }

        return $somme % 10 === 0;
    }

    private static function siret(CandidatureRelais $c): array
    {
        $titre = 'SIRET et entreprise active';
        $siret = (string) $c->siret;

        if (! self::siretValide($siret)) {
            return ['ok' => false, 'titre' => $titre, 'detail' => 'Numéro de SIRET invalide (' . ($siret ?: 'absent') . ').'];
        }

        // Annuaire public des entreprises (gratuit, sans clé).
        try {
            $reponse = Http::timeout(8)->acceptJson()
                ->get('https://recherche-entreprises.api.gouv.fr/search', ['q' => $siret, 'per_page' => 1]);
        } catch (\Throwable $e) {
            return ['ok' => null, 'titre' => $titre, 'detail' => 'Annuaire des entreprises injoignable : SIRET à vérifier à la main (annuaire-entreprises.data.gouv.fr).'];
        }

        if (! $reponse->ok()) {
            return ['ok' => null, 'titre' => $titre, 'detail' => 'Annuaire des entreprises indisponible (' . $reponse->status() . ') : à vérifier à la main.'];
        }

        $entreprise = $reponse->json('results.0');
        $etab = collect($entreprise['matching_etablissements'] ?? [])->firstWhere('siret', $siret)
            ?? (($entreprise['siege']['siret'] ?? null) === $siret ? $entreprise['siege'] : null);

        if (! $entreprise || ! $etab) {
            return ['ok' => false, 'titre' => $titre, 'detail' => 'Aucun établissement trouvé avec ce SIRET dans l’annuaire officiel.'];
        }

        $nom = $entreprise['nom_complet'] ?? $entreprise['nom_raison_sociale'] ?? '';
        if ($nom !== '' && blank($c->raison_sociale)) {
            $c->raison_sociale = mb_substr($nom, 0, 191);
        }

        if (($etab['etat_administratif'] ?? 'A') !== 'A') {
            return ['ok' => false, 'titre' => $titre, 'detail' => 'Établissement FERMÉ dans l’annuaire officiel (' . $nom . ').'];
        }

        $cpOfficiel = (string) ($etab['code_postal'] ?? '');
        $detail = 'Entreprise active : ' . $nom . ' — ' . trim(($etab['adresse'] ?? '') ?: ($cpOfficiel . ' ' . ($etab['libelle_commune'] ?? ''))) . '.';
        if ($cpOfficiel !== '' && $c->code_postal && $cpOfficiel !== $c->code_postal) {
            return ['ok' => null, 'titre' => $titre, 'detail' => $detail . ' ⚠️ Code postal officiel (' . $cpOfficiel . ') différent de celui déclaré (' . $c->code_postal . ').'];
        }

        return ['ok' => true, 'titre' => $titre, 'detail' => $detail];
    }

    private static function adresse(CandidatureRelais $c): array
    {
        $titre = 'Adresse sur l’île';
        $prefixe = self::PREFIXES[$c->territoire] ?? null;

        if (blank($c->adresse) || blank($c->code_postal)) {
            return ['ok' => false, 'titre' => $titre, 'detail' => 'Adresse incomplète.'];
        }
        if ($prefixe && ! str_starts_with((string) $c->code_postal, $prefixe)) {
            return ['ok' => false, 'titre' => $titre, 'detail' => 'Le code postal ' . $c->code_postal . ' n’est pas sur ' . $c->territoire . ' (' . $prefixe . 'xx attendu).'];
        }

        // Base adresse nationale (gratuite) : position exacte du commerce.
        try {
            $reponse = Http::timeout(8)->acceptJson()->get('https://api-adresse.data.gouv.fr/search/', [
                'q' => $c->adresse . ' ' . $c->code_postal . ' ' . $c->ville,
                'postcode' => $c->code_postal,
                'limit' => 1,
            ]);
            $lieu = $reponse->ok() ? $reponse->json('features.0') : null;
        } catch (\Throwable $e) {
            $lieu = null;
        }

        if (! $lieu) {
            return ['ok' => null, 'titre' => $titre, 'detail' => 'Adresse non retrouvée automatiquement : à vérifier sur une carte.'];
        }

        [$lng, $lat] = $lieu['geometry']['coordinates'] ?? [null, null];
        $c->latitude = $lat;
        $c->longitude = $lng;
        $score = (float) ($lieu['properties']['score'] ?? 0);
        $trouvee = $lieu['properties']['label'] ?? '';

        if ($score < 0.5) {
            return ['ok' => null, 'titre' => $titre, 'detail' => 'Adresse approximative (« ' . $trouvee . ' ») : à vérifier sur la carte.'];
        }

        return ['ok' => true, 'titre' => $titre, 'detail' => 'Retrouvée : ' . $trouvee . '.'];
    }

    /**
     * Horaires : au moins N jours d'ouverture, le samedi, et N heures par semaine.
     *
     * @param  array<string, array<int, array{0:string,1:string}>>  $semaine
     */
    public static function horaires(array $semaine): array
    {
        $titre = 'Horaires d’ouverture';
        $regles = config('relais.conditions');
        $jours = 0;
        $minutes = 0;

        foreach (array_keys(CandidatureRelais::JOURS) as $jour) {
            $duree = 0;
            foreach ($semaine[$jour] ?? [] as $plage) {
                $debut = self::minutes($plage[0] ?? null);
                $fin = self::minutes($plage[1] ?? null);
                if ($debut !== null && $fin !== null && $fin > $debut) {
                    $duree += $fin - $debut;
                }
            }
            if ($duree > 0) {
                $jours++;
                $minutes += $duree;
            }
        }

        $heures = round($minutes / 60, 1);
        $samedi = ! empty($semaine['samedi']);
        $resume = $jours . ' jour(s) d’ouverture, ' . str_replace('.', ',', (string) $heures) . ' h par semaine' . ($samedi ? ', samedi compris' : ', fermé le samedi');
        $manques = array_filter([
            $jours < $regles['jours_min'] ? 'moins de ' . $regles['jours_min'] . ' jours' : null,
            $regles['samedi_obligatoire'] && ! $samedi ? 'fermé le samedi' : null,
            $heures < $regles['heures_min'] ? 'moins de ' . $regles['heures_min'] . ' h par semaine' : null,
        ]);

        return [
            'ok' => $manques === [],
            'titre' => $titre,
            'detail' => $resume . '.' . ($manques ? ' Non conforme : ' . implode(', ', $manques) . '.' : ''),
        ];
    }

    private static function minutes(?string $heure): ?int
    {
        if (! $heure || ! preg_match('/^(\d{1,2}):(\d{2})$/', $heure, $m)) {
            return null;
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    private static function photos(CandidatureRelais $c): array
    {
        $manque = array_filter([
            blank($c->photo_devanture) ? 'devanture' : null,
            blank($c->photo_stockage) ? 'coin stockage' : null,
        ]);

        return [
            'ok' => $manque === [] ? true : false,
            'titre' => 'Photos (devanture et coin stockage)',
            'detail' => $manque === [] ? 'Les 2 photos sont jointes : à regarder d’un coup d’œil.' : 'Photo manquante : ' . implode(', ', $manque) . '.',
        ];
    }

    private static function capacite(CandidatureRelais $c): array
    {
        $min = (int) config('relais.conditions.capacite_min');
        $n = (int) $c->capacite_colis;

        return [
            'ok' => $n >= $min,
            'titre' => 'Place pour les colis',
            'detail' => $n . ' colis déclarés (minimum ' . $min . ').',
        ];
    }

    private static function proximite(CandidatureRelais $c): array
    {
        $titre = 'Distance avec les autres points relais';
        if ($c->latitude === null || $c->longitude === null) {
            return ['ok' => null, 'titre' => $titre, 'detail' => 'Position inconnue : non vérifiée.'];
        }

        $min = (int) config('relais.conditions.distance_min_m');
        $plusProche = RelayPoint::query()->active()
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->get(['id', 'name', 'latitude', 'longitude'])
            ->map(fn ($p) => ['nom' => $p->name, 'm' => self::distance($c->latitude, $c->longitude, $p->latitude, $p->longitude)])
            ->sortBy('m')->first();

        if ($plusProche && $plusProche['m'] < $min) {
            return ['ok' => null, 'titre' => $titre, 'detail' => 'Un point relais existe déjà à ' . (int) round($plusProche['m']) . ' m (' . $plusProche['nom'] . ') : utile ou en double ?'];
        }

        return [
            'ok' => true,
            'titre' => $titre,
            'detail' => $plusProche ? 'Point relais le plus proche à ' . self::km($plusProche['m']) . '.' : 'Aucun autre point relais actif : premier du secteur.',
        ];
    }

    private static function doublon(CandidatureRelais $c): array
    {
        $titre = 'Pas déjà inscrit';
        $existant = $c->siret
            ? RelayPoint::where('siret', $c->siret)->value('name')
            : null;
        if ($existant) {
            return ['ok' => false, 'titre' => $titre, 'detail' => 'Ce SIRET est déjà un point relais : ' . $existant . '.'];
        }

        $autre = CandidatureRelais::query()
            ->whereKeyNot($c->id)
            ->whereNotIn('statut', ['refusee', 'sans_suite'])
            ->where(fn ($q) => $q->when($c->siret, fn ($q) => $q->where('siret', $c->siret))
                ->orWhereRaw('LOWER(email) = ?', [mb_strtolower((string) $c->email)]))
            ->latest('id')->first();
        if ($autre) {
            return ['ok' => null, 'titre' => $titre, 'detail' => 'Une autre candidature existe déjà (n°' . $autre->id . ', ' . (CandidatureRelais::STATUTS[$autre->statut] ?? $autre->statut) . ').'];
        }

        return ['ok' => true, 'titre' => $titre, 'detail' => 'Première candidature de ce commerce.'];
    }

    private static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    private static function km(float $m): string
    {
        return $m < 1000 ? (int) round($m) . ' m' : str_replace('.', ',', (string) round($m / 1000, 1)) . ' km';
    }

    /** Résumé texte (alerte e-mail à Emmanuel). */
    public static function resume(CandidatureRelais $c): string
    {
        $lignes = [self::VERDICTS[$c->verdict] ?? 'Non vérifiée'];
        foreach ($c->verifications ?? [] as $r) {
            $icone = $r['ok'] === true ? '✅' : ($r['ok'] === false ? '❌' : '⚠️');
            $lignes[] = $icone . ' ' . $r['titre'] . ' — ' . $r['detail'];
        }

        return implode("\n", $lignes);
    }
}
