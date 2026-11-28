<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cadeau gratuit offert pendant un live, tiré au sort parmi les participants. */
class LiveCadeau extends Model
{
    protected $table = 'live_cadeaux';

    protected $fillable = ['live_session_id', 'listing_id', 'titre', 'statut', 'fin_at', 'nb_participants', 'gagnant_id'];

    protected $casts = ['fin_at' => 'datetime', 'nb_participants' => 'integer'];

    public function live(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class, 'live_session_id');
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function gagnant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'gagnant_id');
    }
}
