<?php

namespace App\Support;

/** Numéros des Outre-mer au format international (liens WhatsApp « wa.me »). */
class Telephone
{
    /** Préfixe local (4 chiffres) → indicatif du pays. */
    private const INDICATIFS = [
        '0262' => '262', '0692' => '262', '0693' => '262', // La Réunion
        '0269' => '262', '0639' => '262',                  // Mayotte
        '0590' => '590', '0690' => '590', '0691' => '590', // Guadeloupe
        '0596' => '596', '0696' => '596', '0697' => '596', // Martinique
        '0594' => '594', '0694' => '594',                  // Guyane
    ];

    /** « 0692 12 34 56 » → « 262692123456 » ; null si le numéro n'est pas reconnu. */
    public static function international(?string $numero): ?string
    {
        $chiffres = preg_replace('/\D/', '', (string) $numero);
        $plus = str_starts_with(trim((string) $numero), '+');

        if ($plus || str_starts_with($chiffres, '00')) {
            $chiffres = ltrim($chiffres, '0');

            return strlen($chiffres) >= 8 && strlen($chiffres) <= 15 ? $chiffres : null;
        }
        if (strlen($chiffres) === 10 && isset(self::INDICATIFS[substr($chiffres, 0, 4)])) {
            return self::INDICATIFS[substr($chiffres, 0, 4)] . substr($chiffres, 1);
        }
        if (strlen($chiffres) === 10 && str_starts_with($chiffres, '0')) {
            return '33' . substr($chiffres, 1); // métropole
        }

        return null;
    }

    /** Lien « tel: » (chiffres et + uniquement). */
    public static function lienAppel(?string $numero): ?string
    {
        $propre = preg_replace('/[^0-9+]/', '', (string) $numero);

        return strlen($propre) >= 6 ? 'tel:' . $propre : null;
    }
}
