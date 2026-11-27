<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Stripe\StripeClient;

/**
 * Relance d'un petit paquet de membres qui ont commencé l'activation de leur
 * portefeuille sans la finir (le formulaire Stripe tournait sans fin dans
 * l'appli). Lancée À LA MAIN par l'admin. Une seule tentative par paquet,
 * et personne n'est relancé deux fois en 30 jours.
 */
class RelancePortefeuille implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const TYPE = 'wallet_activation_reminder';

    public const TAILLE = 15;

    // Une seule tentative (jamais de double envoi) : un refus du serveur mail
    // (421) est attrapé membre par membre, sans relancer tout le paquet.
    public int $tries = 1;

    public array $backoff = [300];

    public int $timeout = 55;

    /** @param int[] $ids */
    public function __construct(public array $ids) {}

    /** Membres à relancer : compte Stripe commencé, dossier pas envoyé, pas relancés depuis 30 jours. */
    public static function cibles(): Collection
    {
        return User::query()
            ->whereNotNull('stripe_account_id')
            ->where(fn ($q) => $q->whereNull('stripe_details_submitted')->orWhere('stripe_details_submitted', false))
            ->where(fn ($q) => $q->whereNull('is_banned')->orWhere('is_banned', false))
            ->where('email', 'not like', '%.invalid')
            ->whereNotIn('id', Notification::where('type', self::TYPE)->where('created_at', '>=', now()->subDays(30))->whereNotNull('user_id')->select('user_id'))
            ->orderBy('id')
            ->pluck('id');
    }

    /** Met les paquets en file, étalés d'une minute (plafond d'e-mails de contact@). */
    public static function lancer(): int
    {
        $ids = self::cibles();
        foreach ($ids->chunk(self::TAILLE)->values() as $i => $paquet) {
            self::dispatch($paquet->values()->all())->delay(now()->addMinutes($i));
        }

        return $ids->count();
    }

    public function handle(): void
    {
        $stripe = filled(env('STRIPE_SECRET')) ? new StripeClient(env('STRIPE_SECRET')) : null;

        foreach (User::whereIn('id', $this->ids)->get() as $u) {
            if ($u->is_banned || $u->stripe_details_submitted
                || Notification::where('user_id', $u->id)->where('type', self::TYPE)->where('created_at', '>=', now()->subDays(30))->exists()) {
                continue;
            }

            // Dossier peut-être envoyé entre-temps sur Stripe : on vérifie d'abord.
            if ($stripe && $u->stripe_account_id) {
                try {
                    $compte = $stripe->accounts->retrieve($u->stripe_account_id);
                    $u->update([
                        'stripe_charges_enabled' => $compte->charges_enabled,
                        'stripe_payouts_enabled' => $compte->payouts_enabled,
                        'stripe_details_submitted' => $compte->details_submitted,
                    ]);
                    if ($compte->details_submitted) {
                        continue;
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            self::envoyerA($u);
        }
    }

    /** Notification (push) + e-mail, selon les réglages du membre. */
    public static function envoyerA(User $u, bool $apercu = false): void
    {
        if (! $apercu) {
            Notification::create([
                'user_id' => $u->id,
                'type' => self::TYPE,
                'title' => self::TITRE,
                'message' => self::MESSAGE,
                'url' => route('stripe.connect.activate', absolute: false),
            ]);
        }

        if ($apercu || $u->accepteNotification(self::TYPE, 'email')) {
            try {
                Mail::html(self::email($u->name ?: 'à vous', route('stripe.connect.activate')), function ($m) use ($u, $apercu) {
                    $m->from('contact@swapiles.com', "Swap'Îles")
                        ->to($u->email)
                        ->subject(($apercu ? '[Aperçu] ' : '') . '💳 Votre portefeuille Swap’Îles : c’est réparé, activez-le en 3 minutes');
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public const TITRE = '💳 C’est réparé : active ton portefeuille';

    public const MESSAGE = 'Reçois l’argent de tes ventes par carte. 3 minutes sur la page sécurisée de Stripe.';

    public static function email(string $nom, string $lien): string
    {
        $nom = e($nom);
        $lien = e($lien);

        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,sans-serif;color:#111827;">
<div style="max-width:600px;margin:0 auto;padding:28px 16px;">
  <div style="background:#fff;border-radius:24px;overflow:hidden;border:1px solid #e5e7eb;">
    <div style="padding:26px;text-align:center;background:#0f766e;color:#fff;">
      <div style="font-size:28px;font-weight:900;">Swap'Îles 🌴</div>
      <div style="font-size:14px;margin-top:6px;">Votre portefeuille vous attend</div>
    </div>
    <div style="padding:28px;">
      <h1 style="font-size:21px;margin:0 0 14px;">Bonjour {$nom},</h1>
      <p style="font-size:16px;line-height:1.7;color:#374151;margin:0 0 12px;">
        Vous aviez commencé à activer votre portefeuille Swap'Îles, mais la page restait parfois bloquée en chargement dans l'appli.
        <strong>C'est réparé</strong>, et nous sommes désolés pour la gêne.
      </p>
      <p style="font-size:16px;line-height:1.7;color:#374151;margin:0 0 12px;">
        Une fois activé, vos acheteurs peuvent <strong>payer par carte</strong>, même depuis une autre île :
        l'argent de vos ventes arrive directement sur votre compte bancaire.
      </p>
      <p style="font-size:16px;line-height:1.7;color:#374151;margin:0 0 20px;">
        Il suffit de 3 minutes sur la page sécurisée de notre partenaire Stripe (IBAN, adresse, pièce d'identité).
      </p>
      <div style="text-align:center;margin:24px 0;">
        <a href="{$lien}" style="display:inline-block;background:#0f766e;color:#fff;text-decoration:none;font-weight:800;padding:14px 26px;border-radius:14px;">
          Activer mon portefeuille
        </a>
      </div>
      <p style="font-size:13px;line-height:1.6;color:#6b7280;margin:14px 0 0;">
        Swap'Îles ne voit jamais votre IBAN ni vos documents : ils sont transmis de façon chiffrée à Stripe.
      </p>
    </div>
    <div style="padding:20px 28px;background:#f9fafb;color:#6b7280;font-size:13px;line-height:1.6;text-align:center;">
      Merci de faire vivre les îles,<br><strong>L'équipe Swap'Îles</strong><br>
      <a href="https://swapiles.com" style="color:#0f766e;">swapiles.com</a> ·
      Vous pouvez couper ces rappels dans Mon compte › Réglages › Notifications.
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }
}
