<?php

namespace App\Console\Commands;

use App\Models\ListingImage;
use App\Support\Vignette;
use Illuminate\Console\Command;

/**
 * Fabrique les vignettes manquantes des photos d'annonces, les plus récentes
 * d'abord, dans une limite de temps (planifié toutes les 5 minutes).
 */
class GenererVignettes extends Command
{
    protected $signature = 'vignettes:generer {--secondes=50 : temps maximum} {--compter : seulement compter}';

    protected $description = 'Fabrique les vignettes WebP des photos d’annonces';

    public function handle(): int
    {
        $fin = microtime(true) + max(5, (int) $this->option('secondes'));
        $faites = 0;
        $manquantes = 0;
        $echecs = 0;
        $total = 0;

        foreach (ListingImage::query()->select('id', 'url')->lazyByIdDesc(500, 'id') as $img) {
            $chemin = Vignette::cheminSource($img->url);
            if ($chemin === null) {
                continue;
            }
            $total++;
            if (is_file(\Illuminate\Support\Facades\Storage::disk('public')->path(Vignette::cheminVignette($chemin)))) {
                continue;
            }
            $manquantes++;
            if ($this->option('compter') || microtime(true) > $fin) {
                continue;
            }
            Vignette::generer($chemin) ? $faites++ : $echecs++;
        }

        // Photos de profil envoyées sur le site : petite version de 240 px.
        foreach (\App\Models\User::query()->select('id', 'avatar')->where('avatar', 'like', '%/storage/avatars/%')->lazyById(500) as $membre) {
            $chemin = Vignette::cheminSource($membre->avatar);
            if ($chemin === null || is_file(\Illuminate\Support\Facades\Storage::disk('public')->path(Vignette::cheminVignette($chemin, Vignette::AVATAR)))) {
                continue;
            }
            $total++;
            $manquantes++;
            if ($this->option('compter') || microtime(true) > $fin) {
                continue;
            }
            Vignette::generer($chemin, Vignette::AVATAR) ? $faites++ : $echecs++;
        }

        if ($this->option('compter')) {
            $racine = \Illuminate\Support\Facades\Storage::disk('public')->path('');
            $this->line('Dossier des photos : ' . (is_writable($racine) ? 'inscriptible' : 'NON inscriptible') . ' | WebP : ' . (function_exists('imagewebp') ? 'oui' : 'NON')
                . ' | utilisateur : ' . (function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : '?'));
            // Essai réel sur la photo la plus récente sans vignette.
            foreach (ListingImage::query()->select('id', 'url')->orderByDesc('id')->limit(50)->get() as $img) {
                $chemin = Vignette::cheminSource($img->url);
                if ($chemin && ! is_file(\Illuminate\Support\Facades\Storage::disk('public')->path(Vignette::cheminVignette($chemin)))) {
                    $ok = Vignette::generer($chemin);
                    $this->line('Essai sur une photo : ' . ($ok ? 'vignette fabriquée' : 'ÉCHEC — ' . Vignette::$raison));
                    break;
                }
            }
        }

        $this->line("Vignettes : {$total} photo(s) · {$faites} fabriquée(s) maintenant · " . ($manquantes - $faites) . ' encore à faire'
            . ($echecs ? " · {$echecs} photo(s) illisible(s) ou absente(s)" : ''));

        return self::SUCCESS;
    }
}
