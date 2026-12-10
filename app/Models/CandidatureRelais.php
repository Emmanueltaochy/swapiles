<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Commerçant qui demande à devenir point relais (à ne pas confondre avec RelayPointRequest : un membre qui veut un relais près de chez lui). */
class CandidatureRelais extends Model
{
    protected $table = 'candidatures_relais';

    public const STATUTS = [
        'nouvelle' => 'Nouvelle (ancien formulaire)',
        'a_valider' => 'À valider',
        'contactee' => 'Commerçant contacté',
        'infos_attendues' => 'En attente d’infos',
        'validee' => 'Validée : charte à accepter',
        'point_relais_cree' => 'Point relais actif',
        'refusee' => 'Refusée',
        'sans_suite' => 'Sans suite',
    ];

    /** Jours de la semaine, dans l'ordre (clés de horaires_semaine). */
    public const JOURS = [
        'lundi' => 'Lundi', 'mardi' => 'Mardi', 'mercredi' => 'Mercredi', 'jeudi' => 'Jeudi',
        'vendredi' => 'Vendredi', 'samedi' => 'Samedi', 'dimanche' => 'Dimanche',
    ];

    public const TYPES_COMMERCE = [
        'epicerie' => 'Épicerie / supérette',
        'tabac_presse' => 'Tabac / presse',
        'boutique' => 'Boutique (mode, cadeaux, déco…)',
        'pressing' => 'Pressing / cordonnerie',
        'telephonie' => 'Téléphonie / informatique',
        'station' => 'Station-service',
        'pharmacie' => 'Pharmacie / parapharmacie',
        'boulangerie' => 'Boulangerie / snack',
        'autre' => 'Autre commerce',
    ];

    protected $attributes = ['statut' => 'nouvelle', 'source' => 'formulaire'];

    protected $fillable = [
        'user_id', 'commerce', 'contact', 'ville', 'territoire', 'telephone', 'email', 'horaires', 'message',
        'source', 'message_id', 'statut', 'relay_point_id', 'notes', 'created_at',
        'type_commerce', 'siret', 'raison_sociale', 'adresse', 'code_postal', 'latitude', 'longitude',
        'horaires_semaine', 'photo_devanture', 'photo_stockage', 'capacite_colis', 'charte_lue_at',
        'verifications', 'verdict', 'verifie_at', 'compte_cree', 'decision_at', 'motif_refus', 'relance_charte_at',
    ];

    protected $casts = [
        'horaires_semaine' => 'array',
        'verifications' => 'array',
        'charte_lue_at' => 'datetime',
        'verifie_at' => 'datetime',
        'decision_at' => 'datetime',
        'relance_charte_at' => 'datetime',
        'compte_cree' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    /** Horaires lisibles : « Lun 9h–12h, 14h–18h · Mar … » (pour la carte et l'admin). */
    public function horairesTexte(): string
    {
        $abreges = ['lundi' => 'Lun', 'mardi' => 'Mar', 'mercredi' => 'Mer', 'jeudi' => 'Jeu', 'vendredi' => 'Ven', 'samedi' => 'Sam', 'dimanche' => 'Dim'];
        $h = fn (string $t) => preg_replace('/^0?(\d+):00$/', '$1h', preg_replace('/^0?(\d+):(\d\d)$/', '$1h$2', $t));
        $parties = [];
        foreach (self::JOURS as $cle => $nom) {
            $plages = $this->horaires_semaine[$cle] ?? [];
            if (! $plages) {
                continue;
            }
            $parties[] = $abreges[$cle] . ' ' . collect($plages)->map(fn ($p) => $h($p[0]) . '–' . $h($p[1]))->implode(', ');
        }

        return $parties ? implode(' · ', $parties) : (string) $this->horaires;
    }

    /** Adresse complète sur une ligne. */
    public function adresseComplete(): string
    {
        return trim(collect([$this->adresse, trim(($this->code_postal ?? '') . ' ' . ($this->ville ?? ''))])->filter()->implode(', '));
    }

    public function photoUrl(string $champ): ?string
    {
        return $this->{$champ} ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->{$champ}) : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function relayPoint(): BelongsTo
    {
        return $this->belongsTo(RelayPoint::class);
    }

    /** Déjà enregistrée ? (même e-mail et même commerce, ou même message reçu). */
    public static function existe(?string $email, string $commerce, ?string $messageId = null): bool
    {
        return static::query()
            ->where(function ($q) use ($email, $commerce, $messageId) {
                $q->where(fn ($q) => $q->whereRaw('LOWER(email) = ?', [mb_strtolower((string) $email)])->whereRaw('LOWER(commerce) = ?', [mb_strtolower($commerce)]));
                if ($messageId) {
                    $q->orWhere('message_id', $messageId);
                }
            })->exists();
    }

    /** Fiche lisible (alerte, Bureau du CEO). */
    public function fiche(): string
    {
        return implode("\n", array_filter([
            'Commerce : ' . $this->commerce . ($this->ville ? ' (' . $this->ville . ')' : ''),
            $this->contact ? 'Contact : ' . $this->contact : null,
            $this->telephone ? 'Téléphone : ' . $this->telephone : null,
            $this->email ? 'E-mail : ' . $this->email : null,
            $this->horaires ? 'Horaires : ' . $this->horaires : null,
            $this->message ? "Message : " . $this->message : null,
            $this->user_id ? 'A déjà un compte Swap’Îles.' : null,
        ]));
    }
}
