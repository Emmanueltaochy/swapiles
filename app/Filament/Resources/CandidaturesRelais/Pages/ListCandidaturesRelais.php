<?php

namespace App\Filament\Resources\CandidaturesRelais\Pages;

use App\Filament\Resources\CandidaturesRelais\CandidatureRelaisResource;
use Filament\Resources\Pages\ListRecords;

class ListCandidaturesRelais extends ListRecords
{
    protected static string $resource = CandidatureRelaisResource::class;

    public function getSubheading(): ?string
    {
        return 'Les commerçants qui veulent DEVENIR point relais. Le site vérifie tout seul le SIRET, l’adresse, les horaires et les photos : ouvre le « Dossier », puis Valider, Demander une précision ou Refuser. Le reste est automatique.';
    }
}
