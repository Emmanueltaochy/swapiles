<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Transaction;
use Carbon\Carbon;

class CleanupPendingTransactions extends Command
{
    protected $signature = 'swapiles:cleanup-pending';

    protected $description = 'Annule les transactions pending abandonnées';

    public function handle(): void
    {
        $transactions = Transaction::where('status', 'pending')
            // Panier du live : payé à la fin du live (filet de sécurité dédié).
            ->where(fn ($q) => $q->whereNull('panier_live')->orWhere('panier_live', '!=', 'en_attente'))
            ->where('created_at', '<', Carbon::now()->subHours(2))
            ->get();

        $count = 0;

        foreach ($transactions as $transaction) {

            // Déjà traitée avec son lot (payée ou annulée) au tour précédent.
            if ($transaction->fresh()->status !== 'pending') {
                continue;
            }

            // Paiement en fait réussi (confirmation arrivée en retard) : on
            // l'enregistre au lieu d'annuler une vente payée.
            if (\App\Support\TransactionPayment::confirmerAupresDeStripe($transaction)) {
                continue;
            }

            $transaction->update([
                'status' => 'cancelled',
                'wallet_status' => 'cancelled',
            ]);

            $count++;
        }

        $this->info("{$count} transactions pending annulées.");
    }
}
