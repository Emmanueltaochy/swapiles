<?php

namespace App\Console\Commands;

use App\Models\RelaisProspect;
use App\Support\ProspectionRelais;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Envoi quotidien des mails de prospection, dans la limite du jour, en
 * commençant par les villes où il y a le plus d'annonces et de demandes de
 * relais. Se met en pause depuis l'admin (bouton « Pause »).
 */
class EnvoyerProspectionRelais extends Command
{
    public const PAUSE = 'relais.prospection.pause';

    /** Bilan du dernier envoi (lu par le bouton de l'admin pour dire pourquoi 0 mail est parti). */
    public const BILAN = 'relais.prospection.dernier_bilan';

    protected $signature = 'relais:prospection-envoyer {--max= : envois au plus (sinon le plafond du jour)} {--ile=} {--force : même en pause (bouton de l’admin)}';

    protected $description = 'Prospection points relais : envoie les mails de présentation du jour';

    public function handle(): int
    {
        if (Cache::get(self::PAUSE) && ! $this->option('force')) {
            $this->info('Envoi automatique en pause.');

            return self::SUCCESS;
        }

        $place = ProspectionRelais::plafondJour() - ProspectionRelais::envoyesAujourdhui();
        $max = min($place, $this->option('max') !== null ? (int) $this->option('max') : $place);
        if ($max <= 0) {
            Cache::put(self::BILAN, ['envoyes' => 0, 'erreurs' => 0, 'cause' => 'plafond'], now()->addHour());
            $this->info('Plafond du jour atteint.');

            return self::SUCCESS;
        }

        ProspectionRelais::recalculerDemande();
        $prospects = RelaisProspect::query()->contactable()
            ->when($this->option('ile'), fn ($q, $ile) => $q->where('territoire', $ile))
            ->orderByDesc('demande')->orderBy('id')
            ->limit($max)->get();

        $envoyes = 0;
        $erreurs = 0;
        $derniereErreur = null;
        foreach ($prospects as $p) {
            // Envoi du matin (planificateur) : une petite pause entre deux mails pour ne
            // pas saturer le serveur mail (code 421), qui sert aussi aux mails des membres.
            if ($envoyes > 0 && app()->runningInConsole() && ! app()->runningUnitTests()) {
                sleep(2);
            }
            try {
                $envoyes += ProspectionRelais::envoyer($p) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
                $erreurs++;
                $derniereErreur = ProspectionRelais::erreurLisible($e);
            }
        }
        Cache::put(self::BILAN, [
            'envoyes' => $envoyes, 'erreurs' => $erreurs, 'erreur' => $derniereErreur,
            'cause' => $prospects->isEmpty() ? 'personne' : ($erreurs > 0 ? 'serveur' : null),
        ], now()->addHour());
        $this->info("Mails envoyés : {$envoyes}");

        return self::SUCCESS;
    }
}
