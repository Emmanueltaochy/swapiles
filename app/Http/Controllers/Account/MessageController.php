<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Message;
use App\Models\ListingOffer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Jobs\SendMessageReceivedEmail;

class MessageController extends Controller
{
    public function index()
    {
        $userId = Auth::id();

        $messages = Message::query()
            ->with(['listing.images', 'sender', 'receiver'])
            ->where(function ($q) use ($userId) {
                $q->where('sender_id', $userId)
                  ->orWhere('receiver_id', $userId);
            })
            ->latest()
            ->get();

        $conversations = $messages
            ->groupBy(function ($message) use ($userId) {
                $otherId = $message->sender_id === $userId ? $message->receiver_id : $message->sender_id;
                return $message->listing_id . '-' . $otherId;
            })
            ->map(function ($items) use ($userId) {
                $dernier = $items->sortByDesc('created_at')->first();
                // Messages reçus pas encore lus dans CETTE conversation.
                $dernier->non_lus = $items->where('receiver_id', $userId)->whereNull('read_at')->count();

                return $dernier;
            })
            ->sortByDesc('created_at');

        // On ne marque plus tout comme lu en ouvrant la liste : chaque
        // conversation passe en « lue » quand on l'ouvre (comme Instagram),
        // sinon les non-lus disparaissaient sans avoir été vus.

        return view('account.messages.index', compact('conversations'));

    }

    public function show(Listing $listing, User $user)
    {
        $authId = Auth::id();

        abort_if($authId === $user->id, 403);

        $isSeller = $listing->user_id === $authId;
        $isBuyer = $listing->user_id === $user->id;

        abort_unless($isSeller || $isBuyer, 403);

        Message::where('listing_id', $listing->id)
            ->where('sender_id', $user->id)
            ->where('receiver_id', $authId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = Message::query()
            ->with(['sender', 'receiver', 'replyTo.sender'])
            ->where('listing_id', $listing->id)
            ->where(function ($q) use ($authId, $user) {
                $q->where(function ($sub) use ($authId, $user) {
                    $sub->where('sender_id', $authId)->where('receiver_id', $user->id);
                })->orWhere(function ($sub) use ($authId, $user) {
                    $sub->where('sender_id', $user->id)->where('receiver_id', $authId);
                });
            })
            ->oldest()
            ->get();

        $pendingOffers = ListingOffer::where('listing_id', $listing->id)
            ->where('seller_id', auth()->id())
            ->where('buyer_id', $user->id)
            ->where('status', 'pending')
            ->latest()
            ->get();

        $exchangeProposals = \App\Models\ExchangeProposal::where('listing_id', $listing->id)
            ->where(function ($q) use ($authId, $user) {
                $q->where('proposer_id', $authId)->where('seller_id', $user->id)
                  ->orWhere('proposer_id', $user->id)->where('seller_id', $authId);
            })
            ->with(['offeredListing.images', 'proposer'])
            ->latest()
            ->get();

        $reponsesRapides = self::reponsesRapides($listing, $authId, $messages->count());

        return view('account.messages.show', compact('listing', 'user', 'messages', 'pendingOffers', 'exchangeProposals', 'reponsesRapides'));
    }

    /** Au-delà de ce nombre de messages, la conversation est lancée : plus de réponses rapides. */
    public const REPONSES_RAPIDES_MAX_MESSAGES = 6;

    /**
     * Réponses rapides proposées au-dessus de la saisie (une puce = un message
     * envoyé par le formulaire normal, donc mêmes règles que s'il était tapé).
     * Dépend du rôle dans la conversation : acheteur, vendeur, ou message direct.
     *
     * @return array<int,string>
     */
    public static function reponsesRapides(?Listing $listing, int $authId, int $nbMessages): array
    {
        if ($nbMessages > self::REPONSES_RAPIDES_MAX_MESSAGES) {
            return [];
        }

        if (! $listing) {
            return ['Bonjour !', 'Merci !'];
        }

        $vendu = $listing->status === 'sold';

        if ($listing->user_id === $authId) {
            return array_values(array_filter([
                $vendu ? null : 'Oui, toujours disponible ✅',
                'Désolé, c’est vendu',
                'Je vous envoie le lien pour payer',
                'On se voit où ?',
                'Merci !',
            ]));
        }

        return array_values(array_filter([
            $vendu ? null : 'Toujours disponible ?',
            $vendu ? null : 'Je le prends !',
            'C’est votre dernier prix ?',
            'On peut se voir où ?',
            $listing->allows_colissimo ? 'Vous envoyez par Colissimo ?' : null,
            'Merci !',
        ]));
    }


    public function showGeneral(User $user)
    {
        $authId = Auth::id();

        abort_if($authId === $user->id, 403);

        Message::whereNull('listing_id')
            ->where('sender_id', $user->id)
            ->where('receiver_id', $authId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $messages = Message::query()
            ->with(['sender', 'receiver', 'replyTo.sender'])
            ->whereNull('listing_id')
            ->where(function ($q) use ($authId, $user) {
                $q->where(function ($sub) use ($authId, $user) {
                    $sub->where('sender_id', $authId)->where('receiver_id', $user->id);
                })->orWhere(function ($sub) use ($authId, $user) {
                    $sub->where('sender_id', $user->id)->where('receiver_id', $authId);
                });
            })
            ->oldest()
            ->get();

        $listing = null;
        $pendingOffers = collect();
        $exchangeProposals = collect();
        $reponsesRapides = self::reponsesRapides(null, $authId, $messages->count());

        return view('account.messages.show', compact('listing', 'user', 'messages', 'pendingOffers', 'exchangeProposals', 'reponsesRapides'));
    }

    public function storeGeneral(Request $request, User $user)
    {
        $authId = Auth::id();

        abort_if($authId === $user->id, 403);

        if ($blocked = $this->blockGuard($request, $user)) {
            return $blocked;
        }

        if ($invalide = $this->valider($request)) {
            return $invalide;
        }

        $screen = $this->screenMessage($request, null, $user->id);
        if (isset($screen['stop'])) {
            return $screen['stop'];
        }

        $message = $this->buildMessage($request, null, $user->id, $screen['flag'] ?? null);

        $this->safeNotifyMessage($user, $message);

        if (($screen['flag']['kind'] ?? null) === 'payment_forced') {
            $this->afterForcedPayment($message, $user);
        }
        if (($screen['flag']['kind'] ?? null) === 'acompte') {
            $this->apresAcompte($message, $user);
        }

        if ($this->veutJson($request)) {
            return $this->reponseJson($message, $user, null);
        }

        return redirect()->route('account.messages.show.general', [
            'user' => $user,
        ]);
    }


    /**
     * Conversation en direct (appelé toutes les quelques secondes par la page
     * ouverte) : dernier message et « en train d'écrire ». Très léger : une
     * requête et une lecture de cache. Ne marque rien comme lu.
     */
    public function etat(Listing $listing, User $user)
    {
        $authId = Auth::id();
        abort_unless($listing->user_id === $authId || $listing->user_id === $user->id, 403);
        abort_if($authId === $user->id, 403);

        return $this->etatConversation($listing->id, $user);
    }

    public function etatGeneral(User $user)
    {
        abort_if(Auth::id() === $user->id, 403);

        return $this->etatConversation(null, $user);
    }

    /** « Je suis en train d'écrire » : retenu quelques secondes. */
    public function ecrit(Listing $listing, User $user)
    {
        $authId = Auth::id();
        abort_unless($listing->user_id === $authId || $listing->user_id === $user->id, 403);
        abort_if($authId === $user->id, 403);
        \Illuminate\Support\Facades\Cache::put(self::cleEcrit($listing->id, $authId, $user->id), 1, 6);

        return response()->noContent();
    }

    public function ecritGeneral(User $user)
    {
        abort_if(Auth::id() === $user->id, 403);
        \Illuminate\Support\Facades\Cache::put(self::cleEcrit(null, Auth::id(), $user->id), 1, 6);

        return response()->noContent();
    }

    private static function cleEcrit(?int $listingId, int $de, int $pour): string
    {
        return 'messages:ecrit:' . ($listingId ?? 0) . ':' . $de . ':' . $pour;
    }

    private function etatConversation(?int $listingId, User $user)
    {
        $authId = Auth::id();

        $dernier = Message::query()
            ->when($listingId, fn ($q) => $q->where('listing_id', $listingId), fn ($q) => $q->whereNull('listing_id'))
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('sender_id', $authId)->where('receiver_id', $user->id))
                ->orWhere(fn ($s) => $s->where('sender_id', $user->id)->where('receiver_id', $authId)))
            ->max('id');

        return response()->json([
            'dernier' => (int) $dernier,
            'ecrit' => (bool) \Illuminate\Support\Facades\Cache::get(self::cleEcrit($listingId, $user->id, $authId)),
        ])->header('Cache-Control', 'no-store');
    }

    public function start(Listing $listing)
    {
        abort_if($listing->user_id === Auth::id(), 403);

        return redirect()->route('account.messages.show', [
            'listing' => $listing,
            'user' => $listing->user,
        ]);
    }

    /**
     * Empêche l'envoi d'un message si l'un des deux membres a bloqué l'autre.
     * Renvoie une redirection à retourner tel quel, ou null si l'échange est permis.
     */
    private function blockGuard(Request $request, User $other): ?\Symfony\Component\HttpFoundation\Response
    {
        $me = Auth::user();

        $texte = match (true) {
            $me->hasBlocked($other) => 'Vous avez bloqué ce membre. Débloquez-le depuis son profil pour lui écrire.',
            $me->isBlockedBy($other) => "Vous ne pouvez plus échanger avec ce membre.",
            default => null,
        };

        if ($texte === null) {
            return null;
        }

        return $this->veutJson($request)
            ? $this->refusJson($texte, 403, ['bloque' => true])
            : back()->with('error', $texte);
    }

    private function safeNotifyMessage(User $user, Message $message): void
    {
        try {
            $message = $message->loadMissing(['listing', 'sender']);

            $url = $message->listing
                ? route('account.messages.show', ['listing' => $message->listing, 'user' => $message->sender], absolute: false)
                : route('account.messages.show.general', ['user' => $message->sender], absolute: false);

            \App\Models\Notification::create([
                'user_id' => $user->id,
                'type' => 'message_received',
                'title' => 'Nouveau message 💬',
                'message' => ($message->sender->name ?? 'Un membre') . ' vous a envoyé un message.',
                'url' => $url,
            ]);

            SendMessageReceivedEmail::dispatch($message->id, $user->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function store(Request $request, Listing $listing, User $user)
    {
        $authId = Auth::id();

        abort_if($authId === $user->id, 403);

        $isSeller = $listing->user_id === $authId;
        $isBuyer = $listing->user_id === $user->id;

        abort_unless($isSeller || $isBuyer, 403);

        if ($blocked = $this->blockGuard($request, $user)) {
            return $blocked;
        }

        if ($invalide = $this->valider($request)) {
            return $invalide;
        }

        $screen = $this->screenMessage($request, $listing->id, $user->id);
        if (isset($screen['stop'])) {
            return $screen['stop'];
        }

        $message = $this->buildMessage($request, $listing->id, $user->id, $screen['flag'] ?? null);

        $this->safeNotifyMessage($user, $message);

        if (($screen['flag']['kind'] ?? null) === 'payment_forced') {
            $this->afterForcedPayment($message, $user);
        }
        if (($screen['flag']['kind'] ?? null) === 'acompte') {
            $this->apresAcompte($message, $user);
        }

        if ($this->veutJson($request)) {
            return $this->reponseJson($message, $user, $listing);
        }

        return redirect()->route('account.messages.show', [
            'listing' => $listing,
            'user' => $user,
        ]);
    }

    /*
     |--------------------------------------------------------------------------
     | Envoi instantané (sans recharger la page)
     |--------------------------------------------------------------------------
     | Le formulaire de la conversation est envoyé en arrière-plan avec
     | « Accept: application/json ». Même chemin que l'envoi classique
     | (blocage, validation, modération, notifications, e-mail, offres) : seul
     | le format de la réponse change. Sans JavaScript, rien ne change.
     */

    private function veutJson(Request $request): bool
    {
        return $request->wantsJson();
    }

    /** Refus en JSON : même phrase que celle affichée par la page. */
    private function refusJson(string $texte, int $statut, array $plus = []): \Illuminate\Http\JsonResponse
    {
        return response()->json(['message' => $texte, 'erreur' => $texte] + $plus, $statut);
    }

    /**
     * Validation : envoi classique inchangé (retour à la page avec l'erreur) ;
     * en JSON, la première erreur, telle que la page l'affiche sous la saisie.
     */
    private function valider(Request $request): ?\Illuminate\Http\JsonResponse
    {
        if (! $this->veutJson($request)) {
            $request->validate(self::messageRules(), self::messageMessages());

            return null;
        }

        $validateur = \Illuminate\Support\Facades\Validator::make($request->all(), self::messageRules(), self::messageMessages());
        if ($validateur->fails()) {
            return $this->refusJson($validateur->errors()->first(), 422, ['errors' => $validateur->errors()->toArray()]);
        }

        return null;
    }

    /**
     * Message créé : la bulle rendue par le MÊME gabarit que la page
     * (partials/bulle), le séparateur de jour s'il faut en ajouter un, et
     * si les réponses rapides doivent encore être proposées.
     */
    private function reponseJson(Message $message, User $user, ?Listing $listing): \Illuminate\Http\JsonResponse
    {
        $authId = Auth::id();
        $message->loadMissing(['sender', 'receiver', 'replyTo.sender']);

        $conversation = Message::query()
            ->when($listing, fn ($q) => $q->where('listing_id', $listing->id), fn ($q) => $q->whereNull('listing_id'))
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('sender_id', $authId)->where('receiver_id', $user->id))
                ->orWhere(fn ($s) => $s->where('sender_id', $user->id)->where('receiver_id', $authId)));

        $precedent = (clone $conversation)->where('id', '<', $message->id)->latest('id')->first();
        $nouveauJour = ! $precedent || $precedent->created_at->toDateString() !== $message->created_at->toDateString();

        $html = view('account.messages.partials.bulle', [
            'message' => $message,
            'user' => $user,
            'listing' => $listing,
            'hasListing' => (bool) $listing,
            'pendingOffers' => collect(),
        ])->render();

        return response()->json([
            'id' => $message->id,
            'html' => trim($html),
            'jour' => $message->created_at->toDateString(),
            'separateur' => $nouveauJour ? trim(view('account.messages.partials.jour', ['date' => $message->created_at])->render()) : null,
            'reponses_rapides' => ! empty(self::reponsesRapides($listing, $authId, (clone $conversation)->count())),
        ], 201)->header('Cache-Control', 'no-store');
    }

    /**
     * Règles : un message OU une pièce jointe (photo/vidéo), l'un des deux suffit.
     */
    private static function messageRules(): array
    {
        return [
            'body' => ['nullable', 'required_without:attachment', 'string', 'max:3000'],
            'reply_to_id' => ['nullable', 'integer'],
            'attachment' => [
                'nullable', 'required_without:body', 'file',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif,image/heic,image/heif,video/mp4,video/quicktime,video/webm,video/3gpp',
                'max:51200', // 50 Mo
            ],
        ];
    }

    private static function messageMessages(): array
    {
        return [
            'body.required_without' => 'Écris un message ou ajoute une photo/vidéo.',
            'attachment.required_without' => 'Écris un message ou ajoute une photo/vidéo.',
            'attachment.mimetypes' => 'Format non supporté : ajoute une photo (JPG, PNG, HEIC…) ou une vidéo (MP4, MOV…).',
            'attachment.max' => 'Fichier trop lourd (50 Mo maximum).',
        ];
    }

    /**
     * Crée le message + stocke la pièce jointe éventuelle sur le disque public.
     */
    private function buildMessage(Request $request, ?int $listingId, int $receiverId, ?array $flag = null): Message
    {
        $path = $type = $mime = null;

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $mime = $file->getMimeType();
            $type = str_starts_with((string) $mime, 'video/') ? 'video' : 'image';
            $path = $file->store('messages', 'public');
        }

        // Réponse à un message : seulement un message de CETTE conversation.
        $replyTo = null;
        if ($request->filled('reply_to_id')) {
            $replyTo = Message::query()->whereKey((int) $request->input('reply_to_id'))
                ->where(fn ($q) => $listingId ? $q->where('listing_id', $listingId) : $q->whereNull('listing_id'))
                ->where(fn ($q) => $q
                    ->where(fn ($s) => $s->where('sender_id', Auth::id())->where('receiver_id', $receiverId))
                    ->orWhere(fn ($s) => $s->where('sender_id', $receiverId)->where('receiver_id', Auth::id())))
                ->value('id');
        }

        return Message::create([
            'listing_id' => $listingId,
            'sender_id' => Auth::id(),
            'receiver_id' => $receiverId,
            'body' => $request->input('body'),
            'reply_to_id' => $replyTo,
            'attachment_path' => $path,
            'attachment_type' => $type,
            'attachment_mime' => $mime,
            'flagged_at' => $flag ? now() : null,
            'flag_kind' => $flag['kind'] ?? null,
            'flag_reason' => $flag['reason'] ?? null,
        ]);
    }

    /*
     |--------------------------------------------------------------------------
     | Modération Partie 1 — détection par mots-clés (sans IA)
     |--------------------------------------------------------------------------
     */

    /**
     * Analyse le message AVANT création.
     *  - Paiement hors plateforme → blocage à l'envoi (Option A : « Envoyer
     *    quand même » ; Option B : non délivré) selon le flag de config.
     *  - Numéro / contact hors plateforme sur les premiers messages → simple
     *    signalement (le message part normalement).
     *
     * @return array{stop?:\Symfony\Component\HttpFoundation\Response, flag?:array}
     */
    private function screenMessage(Request $request, ?int $listingId, int $receiverId): array
    {
        $body = (string) $request->input('body', '');
        $payments = \App\Support\MessageModeration::detectPayment($body);

        if (! empty($payments) && (bool) config('features.moderation_keyword_block', true)) {
            $reason = 'paiement hors plateforme : ' . implode(', ', $payments);

            // Option B : le message n'est pas délivré du tout.
            if (config('features.moderation_block_mode', 'A') === 'B') {
                $texte = \App\Support\MessageModeration::PAYMENT_WARNING_TITLE
                    . ". Utilise le paiement sécurisé Swap'Îles ou les espèces en main propre.";

                return ['stop' => $this->veutJson($request)
                    ? $this->refusJson($texte, 422, ['errors' => ['body' => [$texte]]])
                    : back()->withInput()->withErrors(['body' => $texte])];
            }

            // Option A : blocage à l'envoi tant que l'expéditeur n'a pas confirmé.
            if (! $request->boolean('moderation_confirm')) {
                // Envoi instantané : même avertissement, affiché dans la bulle
                // avec « Envoyer quand même » (la pièce jointe est conservée).
                if ($this->veutJson($request)) {
                    return ['stop' => $this->refusJson(\App\Support\MessageModeration::PAYMENT_WARNING_TITLE, 422, [
                        'moderation' => 'paiement',
                        'lignes' => \App\Support\MessageModeration::paymentWarningLines(),
                    ])];
                }

                return ['stop' => back()
                    ->withInput()
                    ->with('moderation_payment_warning', $payments)
                    // Le champ fichier ne peut pas être re-rempli par le navigateur :
                    // on prévient qu'il faudra ré-attacher la pièce jointe.
                    ->with('moderation_had_attachment', $request->hasFile('attachment'))];
            }

            // Confirmé (« Envoyer quand même ») → message signalé.
            return ['flag' => ['kind' => 'payment_forced', 'reason' => $reason]];
        }

        // Demande d'acompte (arnaque classique) : le message part, mais le
        // destinataire est averti et Emmanuel prévenu.
        if (\App\Support\MessageModeration::detectAcompte($body)) {
            return ['flag' => ['kind' => 'acompte', 'reason' => 'demande d’acompte / d’avance avant de voir l’article']];
        }

        // Signalement discret d'un échange de numéro sur les premiers messages.
        if ($this->isEarlyConversation($listingId, $receiverId)
            && \App\Support\MessageModeration::detectPhone($body)) {
            return ['flag' => ['kind' => 'phone', 'reason' => 'échange de numéro / contact hors plateforme (début de conversation)']];
        }

        return [];
    }

    /** La conversation compte-t-elle moins de 3 messages (donc « au début ») ? */
    private function isEarlyConversation(?int $listingId, int $otherId): bool
    {
        $me = Auth::id();

        $query = Message::query()->where(function ($q) use ($me, $otherId) {
            $q->where(fn ($x) => $x->where('sender_id', $me)->where('receiver_id', $otherId))
                ->orWhere(fn ($x) => $x->where('sender_id', $otherId)->where('receiver_id', $me));
        });

        $listingId ? $query->where('listing_id', $listingId) : $query->whereNull('listing_id');

        return $query->count() < 3;
    }

    /**
     * Demande d'acompte : notification au destinataire (une fois par
     * conversation) et alerte à Emmanuel (une fois par conversation et par jour).
     */
    private function apresAcompte(Message $message, User $receiver): void
    {
        try {
            $url = $message->listing_id
                ? route('account.messages.show', ['listing' => $message->listing_id, 'user' => $message->sender_id], absolute: false)
                : route('account.messages.show.general', ['user' => $message->sender_id], absolute: false);

            if (! \App\Models\Notification::where('user_id', $receiver->id)->where('type', 'moderation_acompte')->where('url', $url)->exists()) {
                \App\Models\Notification::create([
                    'user_id' => $receiver->id,
                    'type' => 'moderation_acompte',
                    'title' => '⚠️ Demande d’acompte : prudence',
                    'message' => \App\Support\MessageModeration::ACOMPTE_AVERTISSEMENT,
                    'url' => $url,
                ]);
            }

            $cle = 'acompte:alerte:' . min($message->sender_id, $message->receiver_id) . '-' . max($message->sender_id, $message->receiver_id) . '-' . ($message->listing_id ?? 0);
            if (\Illuminate\Support\Facades\Cache::add($cle, 1, now()->addDay())) {
                $expediteur = User::find($message->sender_id);
                $annonce = $message->listing_id ? \App\Models\Listing::find($message->listing_id) : null;
                \App\Support\Agent\Alerte::envoyer(
                    '⚠️ Demande d’acompte suspecte' . ($annonce ? ' : ' . \Illuminate\Support\Str::limit($annonce->title, 50) : ''),
                    implode("\n", array_filter([
                        'Expéditeur : ' . ($expediteur?->name ?? '#' . $message->sender_id) . ' (membre n°' . $message->sender_id . ', inscrit le ' . ($expediteur?->created_at?->format('d/m/Y') ?? '?') . ')',
                        $annonce ? 'Annonce : ' . $annonce->title . ' — ' . $annonce->price . ' € — ' . route('listings.show', $annonce) : null,
                        'Message : « ' . \Illuminate\Support\Str::limit((string) $message->body, 300) . ' »',
                        '',
                        'L’acheteur a été averti dans la conversation. À vérifier : ancienneté du compte, autres annonces, signalements. Si arnaque : bannir le membre dans l’admin.',
                    ], fn ($l) => $l !== null)),
                    rescue(fn () => \App\Filament\Resources\Users\UserResource::getUrl('view', ['record' => $message->sender_id]), url('/admin'), false),
                    'moderation_acompte'
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Après un envoi « quand même » d'un message avec paiement hors plateforme :
     * on avertit le destinataire (bandeau + notification) et on signale à l'admin.
     */
    private function afterForcedPayment(Message $message, User $receiver): void
    {
        try {
            $url = $message->listing_id
                ? route('account.messages.show', ['listing' => $message->listing_id, 'user' => $message->sender_id], absolute: false)
                : route('account.messages.show.general', ['user' => $message->sender_id], absolute: false);

            \App\Models\Notification::create([
                'user_id' => $receiver->id,
                'type' => 'moderation_warning',
                'title' => '⚠️ Paiement hors plateforme',
                'message' => "Un message te propose un paiement hors Swap'Îles. Privilégie le paiement sécurisé ou les espèces en main propre — ne valide jamais un lien de paiement reçu par SMS.",
                'url' => $url,
            ]);

            \App\Support\AdminEvent::notify(
                'Paiement hors plateforme signalé',
                'Un message contenant un mot-clé de paiement hors plateforme (' . ($message->flag_reason ?? '—')
                    . ') a été envoyé malgré l\'avertissement. Expéditeur #' . $message->sender_id
                    . ' → destinataire #' . $message->receiver_id . '.',
                $url,
                'offplatform_payment'
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
