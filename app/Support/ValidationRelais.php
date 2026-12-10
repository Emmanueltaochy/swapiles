<?php

namespace App\Support;

use App\Mail\RelaisMail;
use App\Models\CandidatureRelais;
use App\Models\RelayPoint;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Décisions d'Emmanuel sur une candidature point relais, en un clic.
 *
 *  - valider()  : crée le point relais (caché), le compte du commerçant si
 *                 besoin, et envoie le lien vers l'espace relais. Le point
 *                 apparaît sur la carte TOUT SEUL quand le commerçant accepte
 *                 la charte (activerApresCharte).
 *  - refuser()  : e-mail poli avec le motif.
 *  - preciser() : e-mail qui demande l'information manquante.
 */
class ValidationRelais
{
    public static function valider(CandidatureRelais $c): RelayPoint
    {
        $gerant = User::whereRaw('LOWER(email) = ?', [mb_strtolower((string) $c->email)])->first();
        $compteCree = false;

        if (! $gerant) {
            $gerant = User::create([
                'name' => $c->contact ?: $c->commerce,
                'email' => mb_strtolower((string) $c->email),
                // Mot de passe inconnu de tous : le commerçant entre par son
                // lien d'accès, puis choisit le sien depuis l'espace relais.
                'password' => Hash::make(Str::random(40)),
                'territoire' => $c->territoire,
            ]);
            // Le lien d'accès arrive sur cette adresse : elle est vérifiée à la 1re ouverture.
            $compteCree = true;
        }

        $point = $c->relayPoint ?? RelayPoint::create([
            'name' => $c->commerce,
            'manager_user_id' => $gerant->id,
            'territoire' => $c->territoire,
            'address' => $c->adresse,
            'postal_code' => $c->code_postal,
            'city' => $c->ville,
            'latitude' => $c->latitude,
            'longitude' => $c->longitude,
            'contact_name' => $c->contact,
            'contact_phone' => $c->telephone,
            'opening_hours' => mb_substr($c->horairesTexte(), 0, 191),
            'raison_sociale' => $c->raison_sociale,
            'siret' => $c->siret,
            // Visible sur la carte seulement après acceptation de la charte.
            'is_active' => false,
        ]);

        $c->setRelation('relayPoint', $point);
        $c->forceFill([
            'user_id' => $gerant->id,
            'relay_point_id' => $point->id,
            'statut' => 'validee',
            'decision_at' => now(),
            'compte_cree' => $c->compte_cree || $compteCree,
            'notes' => trim(($c->notes ? $c->notes . "\n" : '') . now()->format('d/m/Y') . ' : validée, lien d’accès envoyé'),
        ])->save();

        Mail::to($c->email)->send(new RelaisMail('bienvenue', "Bienvenue ! Votre point relais Swap'Îles est validé 🎉", [
            'c' => $c,
            'lien' => self::lienAcces($c),
        ]));

        return $point;
    }

    public static function refuser(CandidatureRelais $c, string $motif): void
    {
        $c->forceFill([
            'statut' => 'refusee',
            'decision_at' => now(),
            'motif_refus' => $motif,
            'notes' => trim(($c->notes ? $c->notes . "\n" : '') . now()->format('d/m/Y') . ' : refusée'),
        ])->save();

        Mail::to($c->email)->send(new RelaisMail('refus', 'Votre candidature point relais', ['c' => $c, 'motif' => $motif]));
    }

    public static function preciser(CandidatureRelais $c, string $message): void
    {
        $c->forceFill([
            'statut' => 'infos_attendues',
            'notes' => trim(($c->notes ? $c->notes . "\n" : '') . now()->format('d/m/Y') . ' : précision demandée — ' . $message),
        ])->save();

        Mail::to($c->email)->send(new RelaisMail('precision', 'Votre candidature point relais : une petite précision', ['c' => $c, 'message' => $message]));
    }

    /** Lien personnel vers l'espace relais (connexion directe), valable N jours. */
    public static function lienAcces(CandidatureRelais $c): string
    {
        return URL::temporarySignedRoute('relay.acces', now()->addDays((int) config('relais.acces_jours', 14)), ['candidature' => $c->id]);
    }

    /**
     * Le commerçant vient d'accepter la charte : ses points relais validés
     * apparaissent sur la carte, sans intervention d'Emmanuel.
     */
    public static function activerApresCharte(RelayPoint $point): void
    {
        $c = CandidatureRelais::where('relay_point_id', $point->id)->where('statut', 'validee')->first();
        if (! $c || $point->is_active) {
            return;
        }

        $point->forceFill(['is_active' => true])->save();
        $c->forceFill([
            'statut' => 'point_relais_cree',
            'notes' => trim(($c->notes ? $c->notes . "\n" : '') . now()->format('d/m/Y') . ' : charte acceptée, point relais visible sur la carte'),
        ])->save();

        try {
            \App\Support\Agent\Alerte::envoyer(
                '✅ Nouveau point relais en ligne : ' . $point->name . ' (' . $point->city . ')',
                'Le commerçant a accepté la charte : le point relais est maintenant visible sur la carte.',
                url('/admin/relay-points'),
                'candidature_relais'
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
