<?php

namespace App\Support;

use App\Models\Reglage;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Lancement officiel des lives, à la date choisie dans l'admin.
 *
 * Avant cette date : grand compte à rebours, les acheteurs enregistrent leur
 * carte pour être prêts, et les vendeurs programment leurs lives à partir de
 * la date de lancement (ils ne peuvent pas encore passer en direct ; les
 * admins et testeurs, si, pour les essais).
 */
class LancementLive
{
    public const CLE = 'live_lancement_at';

    public const FUSEAU = 'Indian/Reunion';

    public static function date(): ?Carbon
    {
        $v = Reglage::lire(self::CLE);

        return $v ? Carbon::parse($v) : null;
    }

    /** Lancement annoncé et pas encore arrivé ? */
    public static function avant(): bool
    {
        $d = self::date();

        return $d !== null && $d->isFuture();
    }

    public static function fixer(?string $dateLocale): void
    {
        Reglage::ecrire(self::CLE, $dateLocale ? Carbon::parse($dateLocale, self::FUSEAU)->utc()->toIso8601String() : null);
    }

    /** Peut-il passer en direct maintenant ? (avant le lancement : seulement admins et testeurs) */
    public static function peutDemarrer(?User $user): bool
    {
        if (! self::avant()) {
            return true;
        }

        return $user && ($user->isAdmin() || in_array(mb_strtolower($user->email), array_map('mb_strtolower', config('live.testeurs', [])), true));
    }

    /** « samedi 13 décembre à 19h » (heure de La Réunion). */
    public static function texte(): ?string
    {
        return self::date()?->copy()->setTimezone(self::FUSEAU)->locale('fr')->translatedFormat('l j F \à H\hi');
    }
}
