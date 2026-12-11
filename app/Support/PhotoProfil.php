<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Photo de profil (ou logo d'un pro) : enregistrée avec sa petite version, l'ancienne effacée. */
class PhotoProfil
{
    public static function remplacer(User $user, UploadedFile $fichier): void
    {
        $ancienne = $user->avatar;

        $path = $fichier->store('avatars', 'public');
        Vignette::generer($path, Vignette::AVATAR);
        $user->forceFill(['avatar' => Storage::url($path)])->save();

        // L'ancienne photo, si elle venait d'ici, ne sert plus à rien.
        if (is_string($ancienne) && str_starts_with($ancienne, '/storage/avatars/')) {
            $chemin = substr($ancienne, strlen('/storage/'));
            Storage::disk('public')->delete([$chemin, Vignette::cheminVignette($chemin, Vignette::AVATAR)]);
        }
    }
}
