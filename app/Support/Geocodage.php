<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Adresse → position sur la carte, avec la Base Adresse Nationale
 * (api-adresse.data.gouv.fr, gratuite). Null si l'adresse n'est pas trouvée
 * ou si le service ne répond pas : rien ne bloque, la carte n'est juste pas
 * affichée.
 */
class Geocodage
{
    /** @return array{0: float, 1: float}|null [latitude, longitude] */
    public static function adresse(?string $adresse): ?array
    {
        $adresse = trim((string) $adresse);
        if (mb_strlen($adresse) < 6) {
            return null;
        }

        try {
            $reponse = Http::timeout(6)->acceptJson()->get('https://api-adresse.data.gouv.fr/search/', ['q' => $adresse, 'limit' => 1]);
            $point = $reponse->ok() ? ($reponse->json('features.0') ?? null) : null;
            if (! $point || (float) ($point['properties']['score'] ?? 0) < 0.4) {
                return null;
            }
            [$lng, $lat] = $point['geometry']['coordinates'];

            // Uniquement les Outre-mer servis par Swap'Îles (codes postaux 971 à 976).
            if (! preg_match('/^97[1-6]/', (string) ($point['properties']['postcode'] ?? ''))) {
                return null;
            }

            return [round((float) $lat, 7), round((float) $lng, 7)];
        } catch (\Throwable) {
            return null;
        }
    }
}
