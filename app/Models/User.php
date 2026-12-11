<?php

namespace App\Models;

use App\Jobs\SendPasswordResetEmail;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use App\Support\AdminEvent;
use Illuminate\Notifications\Notifiable;
use App\Notifications\ResetPasswordSwapiles;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;

class User extends Authenticatable implements FilamentUser
{
    /**
     * Contrôle l'accès au panneau d'administration Filament.
     *
     * En production, Filament exige cette méthode : sans elle, personne ne peut
     * ouvrir /admin (erreur 403). L'accès est réservé aux e-mails administrateurs
     * (liste configurable via ADMIN_EMAILS dans le .env, séparés par des virgules).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin();
    }

    /** L'utilisateur fait-il partie des administrateurs (liste ADMIN_EMAILS) ? */
    public function isAdmin(): bool
    {
        if ($this->is_banned) {
            return false;
        }

        $admins = array_filter(array_map(
            'trim',
            explode(',', (string) env('ADMIN_EMAILS', 'cabinet@taochyconsulting.fr'))
        ));

        $admins = array_map('strtolower', $admins);

        return in_array(strtolower((string) $this->email), $admins, true);
    }

    protected static function booted(): void
    {
        // Chaque compte a son code de parrainage dès sa création (LEA974…).
        static::creating(function ($user) {
            if (empty($user->code_parrainage)) {
                $user->code_parrainage = \App\Support\CodeParrainage::generer((string) $user->name, $user->territoire);
            }
        });

        static::created(function ($user) {
            AdminEvent::notify(
                'Nouvel utilisateur inscrit',
                ($user->name ?? 'Utilisateur') . ' vient de créer un compte avec l’email ' . ($user->email ?? '-'),
                url('/admin/users/' . $user->id),
                'user_registered'
            );
        });

        // Un membre banni supprimé garde son e-mail bloqué : impossible de se
        // réinscrire avec la même adresse (la liste noire survit au compte).
        static::deleting(function ($user) {
            if ($user->is_banned) {
                \App\Models\BlockedEmail::block($user->email, 'Compte banni puis supprimé');
            }

            // Les messages sont supprimés en cascade avec le compte : on prévient
            // AVANT (tant qu'ils existent) chaque interlocuteur que le membre a
            // quitté Swap'Îles, pour qu'il comprenne la disparition du fil.
            static::notifyConversationPartnersOfDeletion($user);
        });
    }

    /** Prévient les interlocuteurs qu'un membre supprimé a quitté Swap'Îles. */
    protected static function notifyConversationPartnersOfDeletion(self $user): void
    {
        try {
            $partnerIds = \App\Models\Message::query()
                ->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('receiver_id', $user->id))
                ->get(['sender_id', 'receiver_id'])
                ->flatMap(fn ($m) => [$m->sender_id, $m->receiver_id])
                ->reject(fn ($id) => $id === null || (int) $id === (int) $user->id)
                ->unique()
                ->values();

            foreach ($partnerIds as $partnerId) {
                \App\Models\Notification::create([
                    'user_id' => $partnerId,
                    'type' => 'user_deleted',
                    'title' => 'Membre parti',
                    'message' => 'Un membre avec qui tu échangeais a quitté Swap’Îles (compte supprimé). La conversation a été fermée.',
                    'url' => null,
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'email_verified_at', 'notification_prefs',
        'sharetribe_id', 'phone', 'avatar',
        'stripe_account_id', 'territoire',
        'stripe_charges_enabled', 'stripe_payouts_enabled',
        'stripe_details_submitted', 'stripe_onboarding_complete',
        'address_line1', 'address_line2', 'postal_code', 'city', 'country_code',
        'comment_connu', 'is_pro', 'is_banned',
        'rating', 'transactions_count',
    ];

    protected $hidden = [
        'password', 'remember_token', 'encheres_carte_pm',
    ];

    protected $casts = [
        'nouveautes_envoyees_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'notification_prefs' => 'array',
        'recommandations_envoyees_at' => 'datetime',
        'appli_vue_at' => 'datetime',
        'note_demandee_at' => 'datetime',
        'note_native_due_at' => 'datetime',
        'note_native_at' => 'datetime',
        'pro_valide_at' => 'datetime',
        'pro_retrait_boutique' => 'boolean',
        'pro_horaires' => 'array',
        'pro_telephone_public' => 'boolean',
        'pro_whatsapp' => 'boolean',
        'pro_livraison' => 'boolean',
        'live_autorise' => 'boolean',
        'live_interet_at' => 'datetime',
        'live_demande_at' => 'datetime',
        'is_pro' => 'boolean',
        'is_banned' => 'boolean',
        'encheres_conditions_at' => 'datetime',
        'vendeur_fondateur_at' => 'datetime',
        'encheres_carte_at' => 'datetime',
        'pro_commission_offerte_jusqua' => 'date',
        'encheres_impayees' => 'integer',
        'rating' => 'decimal:2',
    ];

    public function sendPasswordResetNotification($token): void
    {
        SendPasswordResetEmail::dispatch($this->id, $token);
    }

    public function listings()
    {
        return $this->hasMany(Listing::class);
    }

    /** Points relais que le vendeur accepte par défaut pour ses dépôts. */
    public function acceptedRelayPoints()
    {
        return $this->belongsToMany(RelayPoint::class, 'relay_point_user');
    }

    /** Points relais que cet utilisateur GÈRE en tant que commerçant. */
    public function managedRelayPoints()
    {
        return $this->hasMany(RelayPoint::class, 'manager_user_id');
    }

    /** Cet utilisateur gère-t-il au moins un point relais ? */
    public function managesAnyRelay(): bool
    {
        return $this->managedRelayPoints()->exists();
    }

    public function favorites()
    {
        return $this->belongsToMany(Listing::class, 'favorites')
            ->withTimestamps();
    }

    /** Identifiants des annonces mises en favori, charges une seule fois. */
    protected ?array $favorisCharges = null;

    /**
     * Les cartes d'annonce doivent savoir si l'article est deja en favori.
     * Sans cette mise en cache, chaque vignette declenchait sa propre requete :
     * 24 requetes pour une page d'accueil, 48 pour une recherche.
     */
    public function favoriteListingIds(): array
    {
        return $this->favorisCharges ??= $this->favorites()->pluck('listings.id')->all();
    }

    public function aEnFavori(int $listingId): bool
    {
        return in_array($listingId, $this->favoriteListingIds(), true);
    }

    public function sentMessages()
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function receivedMessages()
    {
        return $this->hasMany(Message::class, 'receiver_id');
    }

    public function sales()
    {
        return $this->hasMany(Transaction::class, 'seller_id');
    }

    public function purchases()
    {
        return $this->hasMany(Transaction::class, 'buyer_id');
    }

    public function reviewsGiven()
    {
        return $this->hasMany(Review::class, 'reviewer_id');
    }

    public function reviewsReceived()
    {
        return $this->hasMany(Review::class, 'reviewed_id');
    }

    /**
     * Recalcule la note ⭐ du membre = moyenne des avis reçus (0 s'il n'y en a
     * pas). Appelé après chaque nouvel avis. saveQuietly pour ne pas déclencher
     * d'événements de modèle.
     */
    public function recomputeRating(): void
    {
        $avg = $this->reviewsReceived()->avg('rating');
        $this->forceFill(['rating' => $avg ? round((float) $avg, 2) : 0])->saveQuietly();
    }
    public function favoriteAlerts()
    {
        return $this->hasMany(\App\Models\FavoriteAlert::class);
    }
    public function followedSellers()
    {
        return $this->belongsToMany(User::class, 'seller_follows', 'follower_id', 'seller_id')
            ->withTimestamps();
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'seller_follows', 'seller_id', 'follower_id')
            ->withTimestamps();
    }

    /**
     * Ce membre utilise-t-il l'application ? (ouverte connectée, ou téléphone
     * enregistré pour les notifications, ces 90 derniers jours). Sert à ne
     * pas lui proposer de télécharger une appli qu'il a déjà.
     */
    public function utiliseLAppli(): bool
    {
        $depuis = now()->subDays(90);

        if ($this->appli_vue_at && $this->appli_vue_at->greaterThanOrEqualTo($depuis)) {
            return true;
        }

        return \App\Models\DeviceToken::query()
            ->where('user_id', $this->id)
            ->where('last_seen_at', '>=', $depuis)
            ->exists();
    }

    /** Cet utilisateur suit-il le dressing de ce membre ? */
    public function suit(int|User $vendeur): bool
    {
        $id = $vendeur instanceof User ? $vendeur->id : $vendeur;

        return $this->followedSellers()->where('seller_id', $id)->exists();
    }

    /** Membres que CET utilisateur a bloqués. */
    public function blockedUsers()
    {
        return $this->belongsToMany(User::class, 'user_blocks', 'blocker_id', 'blocked_id')
            ->withTimestamps();
    }

    /** Membres qui ont bloqué CET utilisateur. */
    public function blockedByUsers()
    {
        return $this->belongsToMany(User::class, 'user_blocks', 'blocked_id', 'blocker_id')
            ->withTimestamps();
    }

    /** Cet utilisateur a-t-il bloqué le membre donné ? */
    public function hasBlocked(int|User $user): bool
    {
        $id = $user instanceof User ? $user->id : $user;

        return $this->blockedUsers()->where('users.id', $id)->exists();
    }

    /** Cet utilisateur est-il bloqué par le membre donné ? */
    public function isBlockedBy(int|User $user): bool
    {
        $id = $user instanceof User ? $user->id : $user;

        return $this->blockedByUsers()->where('users.id', $id)->exists();
    }

    /**
     * Un échange (message) est-il possible entre cet utilisateur et l'autre ?
     * Impossible si l'un des deux a bloqué l'autre.
     */
    public function canInteractWith(int|User $user): bool
    {
        $id = $user instanceof User ? $user->id : $user;

        return ! $this->hasBlocked($id) && ! $this->isBlockedBy($id);
    }

    /** Signalements émis par cet utilisateur. */
    public function reportsMade()
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    /**
     * Suppression du compte à la demande de l'utilisateur (exigence RGPD +
     * stores).
     *
     *  - Sans historique financier : suppression pure et simple (les annonces
     *    et messages disparaissent en cascade).
     *  - Avec des transactions (achat/vente) : on ne peut pas effacer les
     *    enregistrements comptables (obligation légale de conservation). On
     *    ANONYMISE alors le compte — toutes les données personnelles sont
     *    effacées, l'adresse e-mail est libérée, les annonces sont retirées de
     *    la vente — tout en gardant les lignes de transaction sans identité.
     *
     * @return string 'deleted' ou 'anonymized'
     */
    /**
     * Ce membre accepte-t-il ce type de notification sur ce canal ?
     *
     * Par defaut TOUT est accepte : un membre qui n'a jamais touche a ses
     * reglages continue de recevoir ce qu'il recevait avant. Les notifications
     * liees a une vente ou a la securite du compte passent toujours.
     *
     * @param  string  $canal  'push' ou 'email'
     */
    public function accepteNotification(?string $type, string $canal): bool
    {
        $categorie = \App\Support\NotificationPreferences::categorieDuType($type);

        if ($categorie === null) {
            return true;
        }

        $prefs = $this->notification_prefs;
        $parDefaut = \App\Support\NotificationPreferences::parDefaut($categorie);

        // Rien d'enregistré pour cette catégorie : son réglage par défaut.
        // Les vues et les favoris sont donc coupés tant que le membre ne les
        // a pas activés lui-même.
        if (! is_array($prefs) || ! array_key_exists($categorie, $prefs)) {
            return $parDefaut;
        }

        return (bool) ($prefs[$categorie][$canal] ?? $parDefaut);
    }

    /** Le membre veut-il être prévenu de ce type, par au moins un canal ? */
    public function veutEtrePrevenu(string $type): bool
    {
        return $this->accepteNotification($type, 'push') || $this->accepteNotification($type, 'email');
    }

    public function deleteOrAnonymize(): string
    {
        $hasFinancialHistory = $this->sales()->exists() || $this->purchases()->exists();

        if (! $hasFinancialHistory) {
            $this->delete();

            return 'deleted';
        }

        // Retire ses annonces de la vente (masquées).
        $this->listings()->update(['status' => 'draft']);

        // Efface toutes les données personnelles, libère l'e-mail réel.
        $this->forceFill([
            'name' => 'Compte supprimé',
            'email' => 'deleted-' . $this->id . '@swapiles.invalid',
            'phone' => null,
            'avatar' => null,
            'address_line1' => null,
            'address_line2' => null,
            'postal_code' => null,
            'city' => null,
            'password' => bcrypt(\Illuminate\Support\Str::random(40)),
            'is_banned' => true,
        ])->saveQuietly();

        return 'anonymized';
    }

    /**
     * Critères de complétion du profil (pour la barre de progression + le badge).
     *
     * @return array<int,array{key:string,label:string,hint:string,done:bool}>
     */
    public function profileChecklistItems(): array
    {
        $hasAddress = filled($this->address_line1) && filled($this->postal_code) && filled($this->city);

        $paymentsOn = $this->stripe_account_id
            && $this->stripe_charges_enabled
            && $this->stripe_payouts_enabled
            && $this->stripe_details_submitted;

        return [
            ['key' => 'avatar', 'label' => 'Photo de profil', 'hint' => 'Ajoutez une photo pour inspirer confiance', 'done' => filled($this->avatar)],
            ['key' => 'email', 'label' => 'E-mail vérifié', 'hint' => 'Confirmez votre adresse e-mail', 'done' => ! is_null($this->email_verified_at)],
            ['key' => 'phone', 'label' => 'Téléphone', 'hint' => 'Renseignez votre numéro', 'done' => filled($this->phone)],
            ['key' => 'address', 'label' => 'Adresse complète', 'hint' => 'Indispensable pour expédier vos ventes', 'done' => $hasAddress],
            ['key' => 'payments', 'label' => 'Paiements activés (CB)', 'hint' => 'Recevez vos ventes en CB sécurisé', 'done' => (bool) $paymentsOn],
            ['key' => 'listing', 'label' => 'Première annonce publiée', 'hint' => 'Mettez un article en vente', 'done' => $this->listings()->exists()],
        ];
    }

    /** Pourcentage de complétion du profil (0-100). */
    public function profileCompletion(): int
    {
        $items = $this->profileChecklistItems();
        $done = 0;
        foreach ($items as $item) {
            if ($item['done']) {
                $done++;
            }
        }

        return count($items) > 0 ? (int) round($done / count($items) * 100) : 0;
    }

    public function hasCompleteProfile(): bool
    {
        return $this->profileCompletion() >= 100;
    }
}


