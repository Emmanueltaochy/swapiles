<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Horaires d'ouverture d'une boutique : 2 plages par jour au plus (matin,
 * après-midi), saisies « 08:30 → 12:00 · 14:00 → 18:30 ». Un jour sans plage
 * = fermé. Format stocké : ['lundi' => [['08:30', '12:00'], ['14:00', '18:30']], …].
 */
class Horaires
{
    public const JOURS = [
        'lundi' => 'Lundi', 'mardi' => 'Mardi', 'mercredi' => 'Mercredi', 'jeudi' => 'Jeudi',
        'vendredi' => 'Vendredi', 'samedi' => 'Samedi', 'dimanche' => 'Dimanche',
    ];

    private const ABREGES = ['lundi' => 'Lun', 'mardi' => 'Mar', 'mercredi' => 'Mer', 'jeudi' => 'Jeu', 'vendredi' => 'Ven', 'samedi' => 'Sam', 'dimanche' => 'Dim'];

    /** Fuseau horaire de chaque territoire (« ouvert maintenant » à l'heure de l'île). */
    private const FUSEAUX = [
        'La Réunion' => 'Indian/Reunion',
        'Mayotte' => 'Indian/Mayotte',
        'Guadeloupe' => 'America/Guadeloupe',
        'Martinique' => 'America/Martinique',
        'Guyane' => 'America/Cayenne',
    ];

    /** Règles de validation du formulaire (champs horaires[jour][m1|m2|a1|a2]). */
    public static function regles(): array
    {
        $regles = ['horaires' => ['nullable', 'array']];
        foreach (array_keys(self::JOURS) as $jour) {
            foreach (['m1', 'm2', 'a1', 'a2'] as $champ) {
                $regles["horaires.$jour.$champ"] = ['nullable', 'date_format:H:i'];
            }
        }

        return $regles;
    }

    /** Saisie du formulaire → semaine (jours fermés absents). */
    public static function depuisSaisie(?array $saisie): array
    {
        $semaine = [];
        foreach (array_keys(self::JOURS) as $jour) {
            $h = $saisie[$jour] ?? [];
            $plages = [];
            foreach ([['m1', 'm2'], ['a1', 'a2']] as [$debut, $fin]) {
                if (! empty($h[$debut]) && ! empty($h[$fin]) && $h[$fin] > $h[$debut]) {
                    $plages[] = [$h[$debut], $h[$fin]];
                }
            }
            if ($plages) {
                $semaine[$jour] = $plages;
            }
        }

        return $semaine;
    }

    /** Semaine → valeurs du formulaire (pour le pré-remplir). */
    public static function versSaisie(?array $semaine): array
    {
        $saisie = [];
        foreach (array_keys(self::JOURS) as $jour) {
            $plages = $semaine[$jour] ?? [];
            $saisie[$jour] = [
                'm1' => $plages[0][0] ?? '', 'm2' => $plages[0][1] ?? '',
                'a1' => $plages[1][0] ?? '', 'a2' => $plages[1][1] ?? '',
            ];
        }

        return $saisie;
    }

    /** « 8h30 », « 14h ». */
    public static function heure(string $hhmm): string
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm) + [1 => 0]);

        return $h . 'h' . ($m ? str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }

    /** Plages d'un jour : « 8h30 – 12h · 14h – 18h30 » ou « Fermé ». */
    public static function jourTexte(?array $plages): string
    {
        return $plages
            ? collect($plages)->map(fn ($p) => self::heure($p[0]) . ' – ' . self::heure($p[1]))->implode(' · ')
            : 'Fermé';
    }

    /** Résumé sur une ligne : « Lun 8h–12h, 14h–18h · Mar … ». */
    public static function texte(?array $semaine): string
    {
        $parties = [];
        foreach (array_keys(self::JOURS) as $jour) {
            if ($plages = $semaine[$jour] ?? null) {
                $parties[] = self::ABREGES[$jour] . ' ' . collect($plages)->map(fn ($p) => self::heure($p[0]) . '–' . self::heure($p[1]))->implode(', ');
            }
        }

        return implode(' · ', $parties);
    }

    public static function fuseau(?string $territoire): string
    {
        return self::FUSEAUX[$territoire] ?? (string) config('app.timezone', 'Indian/Reunion');
    }

    /** Clé du jour (« lundi »…) d'une date. */
    public static function cleJour(CarbonImmutable $date): string
    {
        return array_keys(self::JOURS)[$date->dayOfWeekIso - 1];
    }

    /**
     * Ouvert en ce moment ? Avec le prochain changement, à l'heure de l'île :
     * ['ouvert' => true, 'texte' => 'Ouvert · ferme à 18h30']
     * ['ouvert' => false, 'texte' => 'Fermé · ouvre demain à 8h30'].
     * Null si aucun horaire n'est renseigné.
     */
    public static function etat(?array $semaine, ?string $territoire, ?\DateTimeInterface $maintenant = null): ?array
    {
        if (! $semaine) {
            return null;
        }

        $tz = self::fuseau($territoire);
        $now = CarbonImmutable::instance($maintenant ?? now())->setTimezone($tz);
        $heure = $now->format('H:i');

        foreach ($semaine[self::cleJour($now)] ?? [] as [$debut, $fin]) {
            if ($heure >= $debut && $heure < $fin) {
                return ['ouvert' => true, 'texte' => 'Ouvert · ferme à ' . self::heure($fin)];
            }
        }

        // Prochaine ouverture : plus tard aujourd'hui, ou un des 7 jours suivants.
        for ($i = 0; $i <= 7; $i++) {
            $jour = $now->addDays($i);
            foreach ($semaine[self::cleJour($jour)] ?? [] as [$debut]) {
                if ($i === 0 && $debut <= $heure) {
                    continue;
                }
                $quand = match ($i) {
                    0 => 'à',
                    1 => 'demain à',
                    default => mb_strtolower(self::JOURS[self::cleJour($jour)]) . ' à',
                };

                return ['ouvert' => false, 'texte' => 'Fermé · ouvre ' . $quand . ' ' . self::heure($debut)];
            }
        }

        return ['ouvert' => false, 'texte' => 'Fermé'];
    }
}
