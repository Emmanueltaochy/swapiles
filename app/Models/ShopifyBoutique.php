<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Boutique Shopify connectée par un vendeur pro, via une app du Dev Dashboard
 * (client credentials grant). Le secret client et le jeton d'accès (24 h) sont
 * chiffrés en base et ne sont jamais renvoyés dans une page, un JSON ou un journal.
 */
class ShopifyBoutique extends Model
{
    protected $table = 'shopify_boutiques';

    protected $fillable = [
        'user_id', 'domaine', 'client_id', 'client_secret', 'jeton', 'jeton_expire_at', 'location_id', 'nom_boutique',
        'connectee_at', 'derniere_synchro_at', 'derniere_erreur', 'dernier_rapport',
    ];

    protected $hidden = ['client_secret', 'jeton'];

    protected $casts = [
        'client_secret' => 'encrypted',
        'jeton' => 'encrypted',
        'jeton_expire_at' => 'datetime',
        'connectee_at' => 'datetime',
        'derniere_synchro_at' => 'datetime',
        'dernier_rapport' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Boutique connectée d'un vendeur, s'il est (toujours) pro. */
    public static function pour(?User $user): ?self
    {
        if (! $user || ! \App\Support\ComptePro::estPro($user)) {
            return null;
        }

        return self::where('user_id', $user->id)->first();
    }
}
