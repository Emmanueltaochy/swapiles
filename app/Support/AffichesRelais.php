<?php

namespace App\Support;

use App\Models\RelayPoint;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;

/**
 * Affiches à imprimer pour les points relais (espace relais › Affiches).
 *
 * Chaque affiche est personnalisée : nom du commerce, adresse, horaires et un
 * QR code vers l'appli (suivi : quelle affiche, quel relais a fait venir le
 * membre). Générées en PDF (Dompdf) et en page web pour l'aperçu.
 */
class AffichesRelais
{
    /** Clé => réglages. « echelle » : 1 = A4 ; l'A3 reprend l'A4 agrandi. */
    public const AFFICHES = [
        'vitrine-a3' => [
            'titre' => 'Grande affiche vitrine',
            'format' => 'A3 · 29,7 × 42 cm',
            'conseil' => 'Sur la vitrine ou la porte d’entrée : visible depuis la rue. Collez-la côté intérieur, avec du scotch double face.',
            'papier' => 'A3', 'vue' => 'vitrine', 'echelle' => 1.414, 'l' => 297, 'h' => 420,
        ],
        'vitrine-a4' => [
            'titre' => 'Affiche vitrine',
            'format' => 'A4 · 21 × 29,7 cm',
            'conseil' => 'La même en plus petit : porte d’entrée, mur près de la caisse, panneau d’affichage.',
            'papier' => 'A4', 'vue' => 'vitrine', 'echelle' => 1, 'l' => 210, 'h' => 297,
        ],
        'comptoir' => [
            'titre' => 'Affichette comptoir',
            'format' => 'A5 · 14,8 × 21 cm',
            'conseil' => 'Près de la caisse : les clients savent qu’ils sont au bon endroit et préparent leur code de retrait.',
            'papier' => 'A5', 'vue' => 'comptoir', 'echelle' => 1, 'l' => 148, 'h' => 210,
        ],
        'autocollants' => [
            'titre' => 'Autocollants « Point relais »',
            'format' => '4 ronds par page A4 · 9,5 cm',
            'conseil' => 'À imprimer sur papier autocollant (ou à scotcher) : porte, caisse, étagère des colis.',
            'papier' => 'A4', 'vue' => 'autocollants', 'echelle' => 1, 'l' => 210, 'h' => 297,
        ],
        'flyers' => [
            'titre' => 'Flyers pour vos clients',
            'format' => '4 par page A4 · format A6',
            'conseil' => 'À poser sur le comptoir ou glisser dans les sacs : vos clients découvrent Swap’Îles et reviennent déposer leurs colis chez vous.',
            'papier' => 'A4', 'vue' => 'flyers', 'echelle' => 1, 'l' => 210, 'h' => 297,
        ],
    ];

    public static function existe(string $cle): bool
    {
        return isset(self::AFFICHES[$cle]);
    }

    /** Lien du QR code : swapiles.com/app (bonne boutique selon le téléphone), avec l'affiche en source. */
    public static function lien(string $cle): string
    {
        return url('/app') . '?src=affiche-' . $cle;
    }

    /** QR code en image PNG (data URI), lisible par Dompdf et par le navigateur. */
    public static function qr(string $texte): string
    {
        $png = (new Writer(new GDLibRenderer(600, 2)))->writeString($texte);

        return 'data:image/png;base64,' . base64_encode($png);
    }

    /** @return array<string, mixed> */
    private static function donnees(string $cle, RelayPoint $point, bool $pourPdf): array
    {
        $a = self::AFFICHES[$cle];

        return [
            'cle' => $cle,
            'a' => $a,
            's' => (float) $a['echelle'],
            'point' => $point,
            'nom' => $point->name,
            'adresse' => $point->fullAddress(),
            'horaires' => Str::limit(trim((string) $point->opening_hours), 150),
            'garde' => (int) config('relais.delai_garde_jours', 10),
            'poids' => rtrim(rtrim(number_format((float) config('relais.poids_max_kg', 15), 1, ',', ''), '0'), ','),
            'qr' => self::qr(self::lien($cle)),
            // Fichier public : chemin disque pour Dompdf, adresse web pour l'aperçu.
            'f' => fn (string $chemin) => $pourPdf ? public_path($chemin) : asset($chemin),
            'pourPdf' => $pourPdf,
        ];
    }

    /** Page web (aperçu dans l'espace relais et dans l'appli). */
    public static function html(string $cle, RelayPoint $point): string
    {
        return view('pdf.affiches.' . self::AFFICHES[$cle]['vue'], self::donnees($cle, $point, false))->render();
    }

    public static function pdf(string $cle, RelayPoint $point): string
    {
        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->setChroot([public_path(), base_path('vendor/dompdf/dompdf')]);
        // Police des affiches (Poppins) : Dompdf range ses mesures dans storage.
        $polices = storage_path('fonts');
        if (! is_dir($polices)) {
            @mkdir($polices, 0775, true);
        }
        $options->set('fontDir', $polices);
        $options->set('fontCache', $polices);
        // Poppins est haute (1,4 em) : ce ratio redonne l'interligne CSS habituel.
        $options->set('fontHeightRatio', 0.72);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('pdf.affiches.' . self::AFFICHES[$cle]['vue'], self::donnees($cle, $point, true))->render(), 'UTF-8');
        $dompdf->setPaper(self::AFFICHES[$cle]['papier'], 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /** Largeur ou hauteur d'écran (px à 96 dpi) d'une longueur en mm. */
    public static function pixels(float $mm): int
    {
        return (int) round($mm * 96 / 25.4);
    }

    public static function nomFichier(string $cle, RelayPoint $point): string
    {
        return 'swapiles-' . $cle . '-' . Str::slug($point->name) . '.pdf';
    }
}
