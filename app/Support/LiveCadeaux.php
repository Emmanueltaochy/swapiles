<?php

namespace App\Support;

use App\Models\LiveCadeau;
use App\Models\LiveSession;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cadeaux gratuits pendant les lives.
 *
 * Le vendeur offre un article ; les spectateurs connectés participent d'un
 * geste ; à la fin du chrono, un gagnant est tiré au hasard. C'est GRATUIT et
 * SANS OBLIGATION D'ACHAT (sinon ce serait une loterie interdite) : aucune
 * condition d'achat, d'offre ou de paiement pour participer.
 */
class LiveCadeaux
{
    public const DUREES = [30, 60, 120];

    public const MESSAGES = [
        'connexion' => 'Connecte-toi pour participer.',
        'interdit' => 'Ton compte ne peut pas participer.',
        'vendeur' => 'Tu ne peux pas participer à ton propre cadeau.',
        'test' => 'Les cadeaux en live sont en test : ils arrivent très bientôt pour tout le monde 🎁',
        'termine' => 'Le tirage est terminé.',
        'deja' => 'Tu participes déjà 🤞',
    ];

    /** Le vendeur lance un cadeau (un seul à la fois). */
    public static function lancer(LiveSession $live, string $titre, int $duree, ?int $listingId = null): LiveCadeau
    {
        abort_unless($live->enDirect(), 409, 'Le live n’est pas en direct.');
        abort_unless(LiveAcces::encheres($live->vendeur), 403, 'Les cadeaux en live sont en test.');
        abort_unless(in_array($duree, self::DUREES, true), 422, 'Durée invalide.');
        if ($listingId) {
            abort_unless($live->articles()->whereKey($listingId)->exists(), 404);
        }

        return DB::transaction(function () use ($live, $titre, $duree, $listingId) {
            abort_if(LiveCadeau::where('live_session_id', $live->id)->where('statut', 'ouvert')->lockForUpdate()->exists(), 409, 'Un cadeau est déjà en cours.');

            $cadeau = LiveCadeau::create([
                'live_session_id' => $live->id,
                'listing_id' => $listingId,
                'titre' => mb_substr(trim($titre), 0, 120),
                'statut' => 'ouvert',
                'fin_at' => now()->addSeconds($duree),
                'nb_participants' => 0,
            ]);
            LiveService::message($live, null, '🎁 Cadeau offert : « ' . $cadeau->titre . ' ». Participe gratuitement, tirage au sort à la fin du chrono !', 'cadeau', $listingId);

            return $cadeau;
        });
    }

    public static function refus(?User $user, LiveSession $live): ?string
    {
        return match (true) {
            ! $user => 'connexion',
            (bool) $user->is_banned => 'interdit',
            $live->estVendeur($user) => 'vendeur',
            ! LiveAcces::encheres($user) => 'test',
            default => null,
        };
    }

    /** @return array{ok:bool, erreur:?string} */
    public static function participer(LiveCadeau $cadeau, ?User $user): array
    {
        $cadeau = self::cloturerSiFini($cadeau);
        if ($refus = self::refus($user, $cadeau->live)) {
            return ['ok' => false, 'erreur' => $refus];
        }
        if ($cadeau->statut !== 'ouvert') {
            return ['ok' => false, 'erreur' => 'termine'];
        }

        $nouveau = DB::table('live_cadeau_participants')->insertOrIgnore([
            'live_cadeau_id' => $cadeau->id,
            'user_id' => $user->id,
            'created_at' => now(),
        ]) > 0;
        if (! $nouveau) {
            return ['ok' => false, 'erreur' => 'deja'];
        }
        LiveCadeau::whereKey($cadeau->id)->increment('nb_participants');
        LiveService::oublierEtat($cadeau->live_session_id);

        return ['ok' => true, 'erreur' => null];
    }

    /** Chrono fini : tirage au sort, une seule fois. */
    public static function cloturerSiFini(LiveCadeau $cadeau): LiveCadeau
    {
        if ($cadeau->statut !== 'ouvert' || $cadeau->fin_at->isFuture()) {
            return $cadeau;
        }

        return DB::transaction(function () use ($cadeau) {
            $c = LiveCadeau::whereKey($cadeau->id)->lockForUpdate()->first();
            if ($c->statut !== 'ouvert') {
                return $c;
            }
            // Un seul tirage, même si plusieurs écrans arrivent en même temps.
            if (LiveCadeau::whereKey($c->id)->where('statut', 'ouvert')->update(['statut' => 'tirage']) === 0) {
                return $c->fresh();
            }
            $participants = DB::table('live_cadeau_participants')->where('live_cadeau_id', $c->id)->pluck('user_id')->all();
            $live = $c->live;

            if ($participants === []) {
                $c->forceFill(['statut' => 'sans_participant'])->save();
                LiveService::message($live, null, '🎁 Pas de participant pour « ' . $c->titre . ' » cette fois.', 'cadeau', $c->listing_id);

                return $c;
            }

            // Tirage équitable : chaque participant a la même chance.
            $gagnantId = (int) $participants[random_int(0, count($participants) - 1)];
            $c->forceFill(['statut' => 'tire', 'gagnant_id' => $gagnantId, 'nb_participants' => count($participants)])->save();
            $gagnant = User::find($gagnantId);
            LiveService::message($live, null, '🎉 ' . ($gagnant->name ?? 'Un membre') . ' gagne « ' . $c->titre . ' » ! (' . count($participants) . ' participant' . (count($participants) > 1 ? 's' : '') . ')', 'cadeau', $c->listing_id);

            Notification::create([
                'user_id' => $gagnantId,
                'type' => 'live_cadeau_gagne',
                'title' => '🎁 Tu as gagné un cadeau !',
                'message' => '« ' . $c->titre . ' », offert par ' . ($live->vendeur->name ?? 'le vendeur') . ' pendant son live. Écris-lui pour convenir de la remise.',
                'url' => route('account.messages.show.general', $live->user_id, absolute: false),
            ]);
            Notification::create([
                'user_id' => $live->user_id,
                'type' => 'live_cadeau_gagne',
                'title' => '🎁 Gagnant de ton cadeau : ' . ($gagnant->name ?? 'un membre'),
                'message' => '« ' . $c->titre . ' » : écris-lui pour convenir de la remise.',
                'url' => route('account.messages.show.general', $gagnantId, absolute: false),
            ]);

            return $c;
        });
    }

    /** Ce que voit chaque personne : le cadeau en cours, ou le résultat récent. */
    public static function etat(LiveSession $live, ?User $user): ?array
    {
        $c = LiveCadeau::where('live_session_id', $live->id)->latest('id')->first();
        if (! $c) {
            return null;
        }
        $c = self::cloturerSiFini($c);
        $moi = $user?->id;
        $gagne = $moi && (int) $c->gagnant_id === (int) $moi;
        // Le résultat reste affiché un moment (plus longtemps pour le gagnant).
        if ($c->statut !== 'ouvert' && $c->updated_at->lt(now()->subSeconds($gagne ? 90 : 25))) {
            return null;
        }
        $article = $c->article()->with('images')->first();

        return [
            'id' => $c->id,
            'titre' => $c->titre,
            'photo' => $article ? Vignette::url($article->images->sortBy('order')->first()?->url) : null,
            'statut' => $c->statut,
            'fin_dans_ms' => $c->statut === 'ouvert' ? max(0, (int) round(now()->diffInMilliseconds($c->fin_at, false))) : 0,
            'nb' => (int) $c->nb_participants,
            'moi_participe' => $moi ? DB::table('live_cadeau_participants')->where('live_cadeau_id', $c->id)->where('user_id', $moi)->exists() : false,
            'gagnant' => $c->gagnant?->name,
            'moi_gagnant' => $gagne,
            'contact_url' => $gagne ? route('account.messages.show.general', $live->user_id, absolute: false) : null,
        ];
    }
}
