<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Une enchère sur un article pendant un live (montants en centimes). */
class LiveEnchere extends Model
{
    protected $table = 'live_encheres';

    protected $fillable = [
        'live_session_id', 'listing_id', 'statut', 'prix_depart', 'pas', 'prix_actuel', 'meneur_id',
        'nb_offres', 'mort_subite', 'duree_secondes', 'fin_at', 'prix_annonce_origine', 'gagnant_id',
        'prix_gagnant', 'rang_gagnant', 'accepte_at', 'paiement_limite_at', 'transaction_id', 'debit_echec',
    ];

    protected $casts = [
        'mort_subite' => 'boolean',
        'fin_at' => 'datetime',
        'accepte_at' => 'datetime',
        'paiement_limite_at' => 'datetime',
        'prix_depart' => 'integer',
        'pas' => 'integer',
        'prix_actuel' => 'integer',
        'prix_gagnant' => 'integer',
        'nb_offres' => 'integer',
    ];

    public function live(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class, 'live_session_id');
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function meneur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'meneur_id');
    }

    public function gagnant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gagnant_id');
    }

    public function offres(): HasMany
    {
        return $this->hasMany(LiveOffre::class, 'live_enchere_id');
    }

    /** Prochaine offre minimale (en centimes). */
    public function offreMinimale(): int
    {
        return (int) $this->nb_offres === 0 ? $this->prix_depart : $this->prix_actuel + $this->pas;
    }
}
