<?php

namespace App\Console\Commands;

use App\Mail\RelaisMail;
use App\Models\CandidatureRelais;
use App\Support\ValidationRelais;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Commerçants validés qui n'ont pas encore accepté la charte (donc pas encore
 * sur la carte) : un rappel automatique, avec un lien d'accès neuf.
 */
class RelancerChartesRelais extends Command
{
    protected $signature = 'relais:relancer-chartes';

    protected $description = 'Rappel aux points relais validés qui n’ont pas encore accepté la charte';

    public function handle(): int
    {
        $jours = (int) config('relais.relance_charte_jours', 3);
        $n = 0;

        CandidatureRelais::query()
            ->where('statut', 'validee')
            ->whereNull('relance_charte_at')
            ->where('decision_at', '<=', now()->subDays($jours))
            ->whereNotNull('email')
            ->each(function (CandidatureRelais $c) use (&$n) {
                try {
                    Mail::to($c->email)->send(new RelaisMail('relance-charte', "Plus qu'une étape pour votre point relais Swap'Îles 📦", [
                        'c' => $c,
                        'lien' => ValidationRelais::lienAcces($c),
                    ]));
                    $c->forceFill(['relance_charte_at' => now()])->save();
                    $n++;
                } catch (\Throwable $e) {
                    report($e);
                }
            });

        $this->info($n . ' rappel(s) envoyé(s).');

        return self::SUCCESS;
    }
}
