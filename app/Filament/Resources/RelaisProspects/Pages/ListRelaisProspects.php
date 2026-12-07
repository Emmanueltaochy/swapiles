<?php

namespace App\Filament\Resources\RelaisProspects\Pages;

use App\Console\Commands\EnvoyerProspectionRelais;
use App\Console\Commands\ProspecterRelais;
use App\Filament\Resources\RelaisProspects\RelaisProspectResource;
use App\Models\RelaisProspect;
use App\Support\ProspectionRelais;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class ListRelaisProspects extends ListRecords
{
    protected static string $resource = RelaisProspectResource::class;

    public function mount(): void
    {
        parent::mount();
        // Tri par demande à jour (annonces et demandes bougent) : recalculé au plus une fois par heure.
        if (! Cache::has('relais.prospection.demande_calculee')) {
            ProspectionRelais::recalculerDemande();
            Cache::put('relais.prospection.demande_calculee', true, now()->addHour());
        }
    }

    public function getSubheading(): ?string
    {
        $derniere = Cache::get('relais.prospection.derniere');
        $pause = Cache::get(EnvoyerProspectionRelais::PAUSE);

        $parIle = RelaisProspect::query()->selectRaw('territoire, COUNT(*) as n, SUM(CASE WHEN email IS NOT NULL AND email != \'\' THEN 1 ELSE 0 END) as e')
            ->groupBy('territoire')->get()
            ->map(fn ($l) => $l->territoire . ' : ' . $l->n . ' commerces (' . (int) $l->e . ' avec e-mail)')->implode(' · ');

        return 'Commerces repérés sur OpenStreetMap qui pourraient devenir points relais. '
            . ($parIle !== '' ? $parIle . ' · ' : '')
            . RelaisProspect::query()->contactable()->count() . ' à contacter par mail · '
            . ProspectionRelais::envoyesAujourdhui() . '/' . ProspectionRelais::plafondJour() . ' mails envoyés aujourd’hui · '
            . RelaisProspect::whereNotNull('contacte_at')->count() . ' contactés, dont ' . RelaisProspect::whereNotNull('clique_at')->count() . ' ont cliqué 👀 et '
            . RelaisProspect::whereNotNull('formulaire_at')->count() . ' ont rempli le formulaire · '
            . ($pause ? '⏸️ envoi automatique en pause' : 'envoi automatique chaque matin à 9 h, villes les plus demandées d’abord')
            . (($demandeAt = Cache::get(ProspecterRelais::DEMANDE . '_at')) && Cache::has(ProspecterRelais::DEMANDE)
                ? ' · ⏳ recherche demandée à ' . Carbon::parse($demandeAt)->format('H:i') . ', elle démarre dans la minute'
                : '')
            . ' · Dernière recherche : ' . (Cache::get(ProspecterRelais::BILAN) ?: ($derniere ? 'le ' . Carbon::parse($derniere)->format('d/m à H:i') : 'aucune encore'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rechercher')
                ->label('Rechercher des commerces')
                ->icon('heroicon-o-magnifying-glass')
                ->schema([
                    Select::make('ile')->label('Île')->required()->default('toutes')
                        ->options(['toutes' => 'Toutes les îles'] + array_combine(array_keys(ProspectionRelais::ILES), array_keys(ProspectionRelais::ILES))),
                ])
                ->action(function (array $data) {
                    Cache::put(ProspecterRelais::DEMANDE, $data['ile'], now()->addHour());
                    Cache::put(ProspecterRelais::DEMANDE . '_at', now()->toIso8601String(), now()->addHour());
                    Notification::make()->title('Recherche lancée 🔎')
                        ->body('Elle démarre dans la minute et prend quelques minutes (carte, puis sites web des commerces). Rechargez la page ensuite.')
                        ->success()->send();
                }),
            Action::make('envoyerJour')
                ->label('Envoyer les mails maintenant')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Envoie la présentation aux commerces « À contacter » qui ont un e-mail, villes les plus demandées d’abord, dans la limite de '
                    . ProspectionRelais::plafondJour() . ' par jour (déjà ' . ProspectionRelais::envoyesAujourdhui() . ' aujourd’hui). '
                    . RelaisProspect::query()->contactable()->count() . ' commerce(s) à contacter avec un e-mail.')
                ->action(function () {
                    $avant = ProspectionRelais::envoyesAujourdhui();
                    Cache::forget(EnvoyerProspectionRelais::BILAN);
                    Artisan::call('relais:prospection-envoyer', ['--force' => true]);
                    $n = ProspectionRelais::envoyesAujourdhui() - $avant;
                    $bilan = (array) Cache::get(EnvoyerProspectionRelais::BILAN, []);
                    if ($n > 0) {
                        Notification::make()->title($n . ' mail(s) envoyé(s)')
                            ->body(($bilan['erreurs'] ?? 0) > 0 ? ProspectionRelais::raisonAucunEnvoi($bilan) : null)
                            ->success()->send();
                    } else {
                        // Dire pourquoi rien n'est parti (plafond, personne à contacter, serveur d'e-mail).
                        Notification::make()->title('Aucun mail envoyé')
                            ->body(ProspectionRelais::raisonAucunEnvoi($bilan))
                            ->warning()->persistent()->send();
                    }
                }),
            Action::make('pause')
                ->label(fn () => Cache::get(EnvoyerProspectionRelais::PAUSE) ? 'Reprendre l’envoi auto' : 'Mettre l’envoi auto en pause')
                ->icon(fn () => Cache::get(EnvoyerProspectionRelais::PAUSE) ? 'heroicon-o-play' : 'heroicon-o-pause')
                ->color('gray')
                ->action(function () {
                    if (Cache::get(EnvoyerProspectionRelais::PAUSE)) {
                        Cache::forget(EnvoyerProspectionRelais::PAUSE);
                        Notification::make()->title('Envoi automatique repris')->success()->send();
                    } else {
                        Cache::forever(EnvoyerProspectionRelais::PAUSE, true);
                        Notification::make()->title('Envoi automatique en pause')->success()->send();
                    }
                }),
        ];
    }
}
