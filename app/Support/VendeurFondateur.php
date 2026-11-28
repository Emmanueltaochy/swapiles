<?php

namespace App\Support;

use App\Models\Notification;
use App\Models\User;

/**
 * « Vendeurs fondateurs » : les premiers vendeurs en live.
 *
 * Ce qu'ils reçoivent (sans coût pour Swap'Îles) : un badge 🌟 visible sur
 * leur profil et pendant leurs lives, et, pour les pros, 0 % de commission
 * pendant 3 mois.
 */
class VendeurFondateur
{
    public const MOIS_SANS_COMMISSION = 3;

    public static function est(?User $user): bool
    {
        return (bool) $user?->vendeur_fondateur_at;
    }

    public static function activer(User $user): void
    {
        $pro = ComptePro::estPro($user);
        $user->forceFill([
            'vendeur_fondateur_at' => $user->vendeur_fondateur_at ?? now(),
            'pro_commission_offerte_jusqua' => $pro ? now()->addMonthsNoOverflow(self::MOIS_SANS_COMMISSION)->toDateString() : $user->pro_commission_offerte_jusqua,
        ])->save();

        Notification::create([
            'user_id' => $user->id,
            'type' => 'vendeur_fondateur',
            'title' => '🌟 Tu es Vendeur fondateur !',
            'message' => 'Merci de faire partie des premiers à vendre en live. Ton badge 🌟 est visible sur ton profil et pendant tes lives'
                . ($pro ? ', et tu ne paies aucune commission pendant ' . self::MOIS_SANS_COMMISSION . ' mois.' : '.'),
            'url' => route('profiles.show', $user, absolute: false),
        ]);
    }

    public static function retirer(User $user): void
    {
        $user->forceFill(['vendeur_fondateur_at' => null, 'pro_commission_offerte_jusqua' => null])->save();
    }
}
