<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une offre (ou une pré-enchère) sur un article d'un live, en centimes. */
class LiveOffre extends Model
{
    protected $table = 'live_offres';

    public const UPDATED_AT = null;

    protected $fillable = ['live_session_id', 'listing_id', 'live_enchere_id', 'user_id', 'montant', 'type', 'created_at'];

    protected $casts = ['montant' => 'integer', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
