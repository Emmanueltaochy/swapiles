<?php

namespace Tests\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/** Candidature point relais complète et réponses simulées des annuaires publics. */
trait FormulaireRelais
{
    /** SIRET valide (clé de Luhn) utilisé dans les tests. */
    protected string $siretTest = '73282932000074';

    protected function formulaireRelais(array $autres = []): array
    {
        $horaires = [];
        foreach (['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'] as $jour) {
            $horaires[$jour] = ['m1' => '08:30', 'm2' => '12:00', 'a1' => '14:00', 'a2' => '18:00'];
        }

        return array_replace_recursive([
            'commerce' => 'Tabac du Port',
            'type_commerce' => 'tabac_presse',
            'siret' => '732 829 320 00074',
            'adresse' => '12 rue du Port',
            'code_postal' => '97460',
            'ville' => 'Saint-Paul',
            'territoire' => 'La Réunion',
            'capacite_colis' => 12,
            'horaires' => $horaires,
            'photo_devanture' => UploadedFile::fake()->image('devanture.jpg', 800, 600),
            'photo_stockage' => UploadedFile::fake()->image('stockage.jpg', 800, 600),
            'contact' => 'Jean Payet',
            'telephone' => '0692 00 00 00',
            'email' => 'jean@tabacduport.re',
            'charte' => '1',
        ], $autres);
    }

    /** Annuaire des entreprises (établissement actif) et base adresse (adresse trouvée). */
    protected function annuairesPublics(string $etat = 'A', float $score = 0.9): void
    {
        Http::fake([
            'recherche-entreprises.api.gouv.fr/*' => Http::response(['results' => [[
                'siren' => '732829320', 'nom_complet' => 'TABAC DU PORT', 'etat_administratif' => 'A',
                'matching_etablissements' => [[
                    'siret' => $this->siretTest, 'adresse' => '12 RUE DU PORT 97460 SAINT-PAUL',
                    'code_postal' => '97460', 'libelle_commune' => 'SAINT-PAUL', 'etat_administratif' => $etat,
                ]],
            ]], 'total_results' => 1]),
            'api-adresse.data.gouv.fr/*' => Http::response(['features' => [[
                'geometry' => ['coordinates' => [55.27, -21.01]],
                'properties' => ['score' => $score, 'label' => '12 Rue du Port 97460 Saint-Paul'],
            ]]]),
        ]);
    }
}
