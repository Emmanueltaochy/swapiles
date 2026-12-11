<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Vignettes légères des photos d'annonces (WebP, 480 px de large).
 *
 * Les listes (accueil, recherche, profils, favoris…) affichaient les photos
 * en taille réelle (~300 Ko chacune) dans de petites cartes : l'appli et le
 * site chargeaient plusieurs Mo pour rien. La vignette est un fichier à côté
 * (storage/app/public/vignettes/480/…webp), servie directement par le serveur
 * web. Tant qu'elle n'existe pas encore, on garde la photo d'origine : jamais
 * d'image cassée. Les vignettes sont fabriquées par `vignettes:generer`.
 */
class Vignette
{
    public const LARGEUR = 480;

    /** Photos de profil : affichées en rond de 40 à 96 px, 240 px suffisent (écrans Retina). */
    public const AVATAR = 240;

    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /** @var array<string,bool> */
    private static array $existe = [];

    /** Raison du dernier échec de fabrication (diagnostic). */
    public static ?string $raison = null;

    /** Adresse de la vignette si elle est prête, sinon l'adresse d'origine. */
    public static function url(?string $url, int $largeur = self::LARGEUR): ?string
    {
        $chemin = self::cheminSource($url);
        if ($chemin === null) {
            return $url;
        }

        $vignette = self::cheminVignette($chemin, $largeur);
        $pret = self::$existe[$vignette] ??= is_file(Storage::disk('public')->path($vignette));

        if (! $pret) {
            return $url;
        }

        // Même forme que l'adresse d'origine (absolue ou relative).
        return substr($url, 0, strpos($url, '/storage/')) . '/storage/' . $vignette;
    }

    /** « listings/12/photo.jpg » à partir de « https://…/storage/listings/12/photo.jpg?x ». */
    /** Photo de profil en petite taille (l'original si la vignette n'est pas encore faite). */
    public static function avatar(?string $url): ?string
    {
        return self::url($url, self::AVATAR);
    }

    public static function cheminSource(?string $url): ?string
    {
        if (! $url || ($pos = strpos($url, '/storage/')) === false) {
            return null;
        }

        $chemin = strtok(substr($url, $pos + strlen('/storage/')), '?#');
        if ($chemin === false || str_contains($chemin, '..') || str_starts_with($chemin, 'vignettes/')
            || ! in_array(strtolower(pathinfo($chemin, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            return null;
        }

        return rawurldecode($chemin);
    }

    public static function cheminVignette(string $chemin, int $largeur = self::LARGEUR): string
    {
        return 'vignettes/' . $largeur . '/' . $chemin . '.webp';
    }

    /**
     * Fabrique la vignette d'une photo. Renvoie true si elle existe ensuite.
     * Photo plus petite que la largeur voulue : simplement réencodée en WebP.
     */
    public static function generer(string $chemin, int $largeur = self::LARGEUR): bool
    {
        $disque = Storage::disk('public');
        $cible = self::cheminVignette($chemin, $largeur);
        if ($disque->exists($cible)) {
            return true;
        }

        $source = $disque->path($chemin);
        if (! function_exists('imagewebp')) {
            self::$raison = 'WebP non disponible dans PHP (GD)';

            return false;
        }
        if (! is_file($source)) {
            self::$raison = 'photo d’origine introuvable';

            return false;
        }

        $contenu = @file_get_contents($source);
        $image = $contenu !== false ? @imagecreatefromstring($contenu) : false;
        if (! $image) {
            self::$raison = 'photo illisible';

            return false;
        }

        // Anciennes photos d'appareil : on respecte le sens de prise de vue.
        if (function_exists('exif_read_data') && preg_match('/\.jpe?g$/i', $chemin)) {
            $orientation = (int) (@exif_read_data($source)['Orientation'] ?? 1);
            $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
            if ($angle !== 0 && ($tournee = imagerotate($image, $angle, 0))) {
                imagedestroy($image);
                $image = $tournee;
            }
        }

        $l = imagesx($image);
        $h = imagesy($image);
        if ($l > $largeur) {
            $nouvelle = imagescale($image, $largeur, (int) round($h * $largeur / $l), IMG_BICUBIC);
            if ($nouvelle) {
                imagedestroy($image);
                $image = $nouvelle;
            }
        }

        $dossier = dirname($disque->path($cible));
        if (! is_dir($dossier) && ! @mkdir($dossier, 0775, true) && ! is_dir($dossier)) {
            self::$raison = 'dossier des vignettes non inscriptible';
            imagedestroy($image);

            return false;
        }

        $temporaire = $disque->path($cible) . '.tmp';
        $ok = @imagewebp($image, $temporaire, 72);
        imagedestroy($image);
        if (! $ok) {
            self::$raison = 'écriture de la vignette impossible';
        }

        // Écriture en deux temps : jamais de vignette à moitié écrite servie.
        return self::$existe[$cible] = $ok && @rename($temporaire, $disque->path($cible));
    }
}
