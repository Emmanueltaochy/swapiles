<?php

namespace App\Jobs;

use App\Models\CandidatureRelais;
use App\Support\VerificationRelais;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Vérifie une candidature point relais en arrière-plan (SIRET, adresse,
 * horaires, photos…), puis prévient Emmanuel avec le résumé : il n'a plus
 * qu'à cliquer « Valider » dans l'admin.
 */
class VerifierCandidatureRelais implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public int $candidatureId, public bool $alerter = true)
    {
    }

    public function handle(): void
    {
        $c = CandidatureRelais::find($this->candidatureId);
        if (! $c) {
            return;
        }

        VerificationRelais::verifier($c);

        if (! $this->alerter) {
            return;
        }

        try {
            \App\Support\Agent\Alerte::envoyer(
                '🏪 Point relais à valider : ' . $c->commerce . ' (' . $c->ville . ') — ' . (VerificationRelais::VERDICTS[$c->verdict] ?? ''),
                $c->fiche() . "\n\nVÉRIFICATIONS AUTOMATIQUES\n" . VerificationRelais::resume($c),
                url('/admin/candidatures-relais'),
                'candidature_relais'
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
