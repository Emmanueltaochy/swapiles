<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\CarnetDiagnostic;
use Illuminate\Console\Command;
use Stripe\StripeClient;

/**
 * Pourquoi l'activation du portefeuille (Stripe Connect) échoue ?
 * Uniquement des chiffres et des raisons techniques : le journal de
 * déploiement est public (jamais de clé, d'e-mail ni d'identifiant).
 */
class DiagnosticStripeActivation extends Command
{
    protected $signature = 'stripe:activation-diagnostic';

    protected $description = 'Diagnostic anonyme de l’activation des portefeuilles Stripe';

    public function handle(): int
    {
        $secret = (string) env('STRIPE_SECRET');
        $publique = (string) env('STRIPE_KEY');
        $mode = fn (string $k) => $k === '' ? 'absente' : (str_contains($k, '_live_') ? 'live' : (str_contains($k, '_test_') ? 'test' : 'format inconnu'));
        $this->line('Clé secrète : ' . $mode($secret) . ' | clé publique : ' . $mode($publique)
            . ($secret !== '' && $publique !== '' && $mode($secret) !== $mode($publique) ? ' ⚠️ MODES DIFFÉRENTS' : ''));

        if ($secret !== '') {
            $stripe = new StripeClient($secret);
            try {
                $plateforme = $stripe->accounts->retrieve();
                $this->line('Compte plateforme : pays ' . $plateforme->country . ' | paiements ' . ($plateforme->charges_enabled ? 'oui' : 'NON') . ' | virements ' . ($plateforme->payouts_enabled ? 'oui' : 'NON'));
            } catch (\Throwable $e) {
                $this->line('Compte plateforme : erreur ' . class_basename($e) . ' — ' . $this->masquer($e->getMessage()));
            }
            try {
                $stripe->accounts->all(['limit' => 1]);
                $this->line('Accès Connect (liste des comptes vendeurs) : ok');
            } catch (\Throwable $e) {
                $this->line('Accès Connect : ERREUR ' . class_basename($e) . ' — ' . $this->masquer($e->getMessage()));
            }
        }

        $avecCompte = User::whereNotNull('stripe_account_id')->count();
        $this->line('Membres avec compte Stripe : ' . $avecCompte
            . ' | dossier envoyé : ' . User::where('stripe_details_submitted', true)->count()
            . ' | virements actifs : ' . User::where('stripe_payouts_enabled', true)->count()
            . ' | commencé sans finir : ' . User::whereNotNull('stripe_account_id')->where(fn ($q) => $q->whereNull('stripe_details_submitted')->orWhere('stripe_details_submitted', false))->count());
        $this->line('Vendeurs avec annonce en ligne sans compte Stripe : ' . User::whereNull('stripe_account_id')
            ->whereHas('listings', fn ($q) => $q->where('status', 'published'))->count());

        $carnet = CarnetDiagnostic::lire('stripe-connect');
        $this->line('Échecs notés (' . count($carnet) . ') :');
        foreach (array_slice($carnet, 0, 12) as $c) {
            $this->line('  ' . ($c['quand'] ?? '?') . ' | ' . ($c['support'] ?? '?') . ' | ' . ($c['etape'] ?? '?') . ' | ' . ($c['type'] ?? '?')
                . ($c['code'] ? ' (' . $c['code'] . ')' : '') . ($c['statut_http'] ? ' HTTP ' . $c['statut_http'] : '') . ' | ' . ($c['message'] ?? ''));
        }

        // Erreurs Stripe dans les journaux récents (message masqué).
        $fichiers = glob(storage_path('logs/*.log')) ?: [];
        usort($fichiers, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $groupes = [];
        foreach (array_slice($fichiers, 0, 4) as $f) {
            $h = @fopen($f, 'r');
            if (! $h) {
                continue;
            }
            while (($ligne = fgets($h)) !== false) {
                if (preg_match('/^\[(\d{4}-\d\d-\d\d \d\d:\d\d)[^\]]*\][^:]+: (.*Stripe.*)$/', $ligne, $m) && str_contains($m[2], 'Stripe')) {
                    $cle = mb_substr($this->masquer(preg_replace('/ \{.*$/', '', $m[2])), 0, 170);
                    $groupes[$cle] = ['n' => ($groupes[$cle]['n'] ?? 0) + 1, 'dernier' => max($groupes[$cle]['dernier'] ?? '', $m[1])];
                }
            }
            fclose($h);
        }
        uasort($groupes, fn ($a, $b) => strcmp($b['dernier'], $a['dernier']));
        $this->line('Erreurs Stripe dans les journaux : ' . count($groupes) . ' sorte(s)');
        foreach (array_slice($groupes, 0, 8, true) as $msg => $g) {
            $this->line('  ' . $g['n'] . ' fois, dernière ' . $g['dernier'] . ' | ' . $msg);
        }

        return self::SUCCESS;
    }

    private function masquer(string $texte): string
    {
        return preg_replace(['/[\w.+-]+@[\w-]+\.[\w.]+/u', '/\b(acct|cus|pi|ch|tr|req|seti|sk|pk|rk)_[A-Za-z0-9_]+\b/', '/\d{4,}/'], ['[e-mail]', '$1_…', '…'], $texte);
    }
}
