<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Schedule::command('swapiles:cleanup-pending')->hourly();

// Relève le nombre de connectés CHAQUE MINUTE pour capter fidèlement les pics
// de visiteurs simultanés (un relevé espacé rate les pics courts).
Schedule::command('traffic:snapshot')->everyMinute()->withoutOverlapping();

// Synchronise l'état des comptes Stripe Connect (charges/payouts/details) :
// Stripe active souvent le compte quelques minutes après l'onboarding, de façon
// asynchrone. Sans ça, un nouveau vendeur ne peut pas encaisser en CB.
Schedule::command('stripe:sync-accounts')->hourly()->withoutOverlapping();

// Libère automatiquement les versements vendeurs en attente
// (ventes finalisées dont le vendeur a configuré son Stripe Connect après coup).
Schedule::command('payouts:release-pending')->everyFifteenMinutes()->withoutOverlapping();

// Filets de sécurité paiement : versement auto (colis expédié depuis longtemps
// sans confirmation) + signalement des ventes non expédiées à rembourser.
Schedule::command('transactions:auto-resolve')->dailyAt('07:00')->withoutOverlapping();

// Rappel « N'oubliez pas votre favori » : chaque jour, on relance les membres
// dont un article favori (encore en ligne) date d'au moins une semaine. Un
// favori n'est relancé qu'une seule fois (colonne favorites.reminded_at).
Schedule::command('favorites:remind')->dailyAt('09:00')->withoutOverlapping();

// Qualité / conversion : masque les annonces publiées sans aucune photo (elles
// nuisent à la conversion sur la page recherche). Idempotent et réversible.
Schedule::command('listings:hide-photoless')->dailyAt('06:30')->withoutOverlapping();

// Relance vendeur : un message resté sans réponse depuis 24 h déclenche un
// e-mail au destinataire (point 8). Une seule relance par message.
Schedule::command('messages:remind-unanswered')->everySixHours()->withoutOverlapping();

// Ménage des jetons d'appareil (notifications push). Un jeton change à chaque
// réinstallation : sans ménage, le nombre d'appareils affiché n'a plus rien à
// voir avec le nombre d'installations réelles.
Schedule::command('push:cleanup-tokens')->weeklyOn(1, '04:00')->withoutOverlapping();

// « Recommandé pour vous » : la commande tourne chaque heure mais n'envoie
// qu'aux membres pour qui il est 18 h–21 h sur leur île, au plus tous les
// 4 jours, et seulement si la sélection est pertinente (config/recommandations.php).
Schedule::command('recommandations:envoyer')->hourlyAt(5)->withoutOverlapping();

// Ventes en cours : « pense à expédier », « tu as reçu ton colis ? »,
// « ton colis t'attend au point relais ». Deux relances au plus par sujet ;
// la nuit, elles attendent le matin chez le membre (PushPolicy).
Schedule::command('ventes:relances')->hourlyAt(20)->withoutOverlapping();

// Point relais : colis non retiré après le délai de garde (charte, 10 jours)
// => le vendeur vient le récupérer, l'admin décide du remboursement.
Schedule::command('relais:garde')->dailyAt('08:15')->withoutOverlapping();

// Ventes en direct : « le live commence dans 15 min » aux membres qui ont
// appuyé sur « Me prévenir ». Une seule fois par live.
Schedule::command('live:rappels')->everyMinute()->withoutOverlapping();

// Replays supprimés par leur vendeur : la vidéo est effacée du stockage
// (plusieurs passages, LiveKit pouvant finir l'envoi après la fin du live).
Schedule::command('live:nettoyer-replays')->everyTenMinutes()->withoutOverlapping();

// Parrainage : purge RGPD des invitations (7 jours), expiration des crédits,
// rappel « ton crédit expire dans 7 jours ».
Schedule::command('parrainage:entretien')->dailyAt('09:12')->withoutOverlapping();

// Accueil « populaires » : on ne garde que 30 jours de vues par jour.
Schedule::call(fn () => \App\Support\Tendances::nettoyer())->dailyAt('04:20')->name('tendances:nettoyer')->withoutOverlapping();

// Mode vacances : le jour du retour, le dressing rouvre tout seul.
Schedule::call(fn () => \App\Support\Vacances::terminerLesRetours())->hourlyAt(2)->name('vacances:retours')->withoutOverlapping();

// Badge « Répond vite » : délai de réponse habituel recalculé chaque nuit.
Schedule::call(fn () => \App\Support\TempsReponse::recalculerTout())->dailyAt('03:35')->name('vendeurs:temps-reponse')->withoutOverlapping();

// « Nouveautés de vos dressings » : récap à 18 h chez chaque membre.
Schedule::call(fn () => \App\Support\NouveautesDressings::envoyer())->hourlyAt(10)->name('dressings:nouveautes')->withoutOverlapping();

// Prospection points relais : repère les commerces (OpenStreetMap) chaque nuit,
// lance la recherche demandée depuis l'admin dans la minute, et envoie les
// mails du jour le matin (plafond quotidien, pause possible depuis l'admin).
// En arrière-plan : la carte peut mettre plusieurs minutes à répondre, sans bloquer les autres tâches.
Schedule::command('relais:prospects')->dailyAt('03:50')->withoutOverlapping(120)->runInBackground();
Schedule::command('relais:prospects --si-demande')->everyMinute()->withoutOverlapping(120)->runInBackground();
// Les mails aux commerces sont désormais envoyés par l'agent directeur, répartis sur la journée.

// Agent directeur (heure de La Réunion) : résumé à 7 h, prospection répartie
// de 8 h à 16 h du lundi au samedi, réponses relevées toutes les heures,
// annuaire des organismes publics chaque semaine.
Schedule::command('agent:directeur rapport')->dailyAt('07:00')->withoutOverlapping(30);
Schedule::command('agent:directeur prospecter')->hourlyAt(5)->between('8:00', '16:59')->days([1, 2, 3, 4, 5, 6])->withoutOverlapping(55);
Schedule::command('agent:directeur reponses')->hourlyAt(35)->between('7:00', '20:59')->withoutOverlapping(30);
Schedule::command('agent:directeur annuaire')->weeklyOn(0, '04:30')->withoutOverlapping(120)->runInBackground();

// Remontées d'annonces : ~1 ancienne annonce remise en avant pour 4 nouvelles,
// sur chaque île, pour que les anciennes ne restent pas oubliées en bas.
Schedule::call(fn () => \App\Support\Remontees::rotation())->hourlyAt(45)->name('annonces:rotation')->withoutOverlapping();

// Conseil au vendeur : beaucoup de vues, pas d'acheteur après 14 jours.
Schedule::call(fn () => \App\Support\ConseilsPrix::envoyer())->dailyAt('10:40')->name('annonces:conseils-prix')->withoutOverlapping();

// Vignettes WebP des photos d'annonces (listes plus légères dans l'appli).
Schedule::command('vignettes:generer --secondes=50')->everyFiveMinutes()->withoutOverlapping();

// Enchères des lives : paiement reçu, ou délai dépassé (2e chance au suivant).
Schedule::call(fn () => \App\Support\LiveEncheres::suivrePaiements())->everyMinute()->name('live:encheres-paiements')->withoutOverlapping();
Schedule::call(fn () => \App\Support\AchatCarteLive::payerPaniersEnAttente())->everyMinute()->name('live:paniers')->withoutOverlapping();

// Boutiques Shopify des pros : stock, prix et nouvelles annonces toutes les 15 minutes.
Schedule::call(fn () => \App\Support\Shopify\ShopifyCatalogue::synchroniserTout())->everyFifteenMinutes()->name('shopify:synchro')->withoutOverlapping(30);

// Points relais validés sans charte acceptée : rappel automatique au commerçant.
Schedule::command('relais:relancer-chartes')->dailyAt('10:15')->withoutOverlapping();
