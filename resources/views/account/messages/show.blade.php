@extends('layouts.app')

@section('title', 'Conversation — Swap\'Îles')

{{-- Page à scripts lourds (paiement, photos, messagerie) : toujours ouverte
     par un rechargement complet, même si l'on y arrive sans recharger
     (redirection). Voir resources/js/app.js. --}}
@push('head')
    <meta name="turbo-visit-control" content="reload">
@endpush

@section('content')

@php
    $hasListing = isset($listing) && $listing;

    $transactionChatBadge = null;

    if ($hasListing) {
        $transactionChatBadge = \App\Models\Transaction::where('listing_id', $listing->id)
            ->where(function ($q) {
                $q->where('buyer_id', auth()->id())
                  ->orWhere('seller_id', auth()->id());
            })
            ->latest()
            ->first();
    }

    $transactionStatusLabels = [
        'pending' => 'Paiement en attente',
        'paid' => 'Paiement confirmé',
        'completed' => 'Transaction terminée',
        'cancelled' => 'Transaction annulée',
    ];

    $shippingStatusLabels = [
        'pending' => 'En attente d’expédition',
        'shipped' => 'Article expédié',
        'received' => 'Article reçu',
    ];

    $iBlockedThem = auth()->user()->hasBlocked($user);
    $theyBlockedMe = auth()->user()->isBlockedBy($user);
    $conversationBlocked = $iBlockedThem || $theyBlockedMe;
    $flaggedPayment = isset($messages) && $messages->contains(fn ($m) => ($m->flag_kind ?? null) === 'payment_forced');
    $initiale = mb_strtoupper(mb_substr($user->name ?? '?', 0, 1));
@endphp

{{-- Conversation plein écran, comme Instagram : en-tête en haut, messages au
     milieu (seuls à défiler), saisie toujours en bas. --}}
<section data-conversation class="fixed inset-x-0 top-0 z-[60] flex flex-col bg-white" style="height:100dvh"
         data-etat-url="{{ $hasListing ? route('account.messages.etat', ['listing' => $listing, 'user' => $user]) : route('account.messages.etat.general', $user) }}"
         data-ecrit-url="{{ $hasListing ? route('account.messages.ecrit', ['listing' => $listing, 'user' => $user]) : route('account.messages.ecrit.general', $user) }}"
         data-dernier="{{ (int) $messages->max('id') }}">

    {{-- En-tête --}}
    <header class="flex shrink-0 items-center gap-3 border-b border-gray-100 bg-white px-2 py-2" style="padding-top:max(8px, env(safe-area-inset-top))">
        <a href="{{ route('account.messages.index') }}" class="grid h-11 w-11 shrink-0 place-items-center rounded-full text-2xl text-gray-800 hover:bg-gray-100" aria-label="Retour aux messages">‹</a>

        <a href="{{ $hasListing ? route('listings.show', $listing) : route('profiles.show', $user) }}" class="flex min-h-11 min-w-0 flex-1 items-center gap-3">
            @if($hasListing && $listing->images->first())
                <img src="{{ \App\Support\Vignette::url($listing->images->first()->url) }}" alt="{{ $listing->title }}" class="h-10 w-10 shrink-0 rounded-full object-cover ring-1 ring-gray-100">
            @else
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-teal-600 font-bold text-white">{{ $initiale }}</span>
            @endif
            <span class="min-w-0 leading-tight">
                <span class="block truncate font-bold text-gray-900">{{ $user->name }}</span>
                <span class="block truncate text-xs text-gray-500">{{ $hasListing ? $listing->title : 'Conversation directe' }}</span>
            </span>
        </a>

        <details class="account-menu relative shrink-0">
            <summary class="grid h-11 w-11 cursor-pointer list-none place-items-center rounded-full text-xl font-bold text-gray-700 hover:bg-gray-100 [&::-webkit-details-marker]:hidden" aria-label="Plus d’options">⋯</summary>
            <div class="absolute right-0 top-12 z-20 w-56 space-y-1 rounded-2xl border border-gray-100 bg-white p-2 shadow-xl">
                @if($hasListing)
                    <a href="{{ route('listings.show', $listing) }}" class="block rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">📦 Voir l’annonce</a>
                @endif
                <a href="{{ route('profiles.show', $user) }}" class="block rounded-xl px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">👤 Voir le profil</a>
                <div class="px-1 py-1">
                    @include('partials.report', ['action' => route('reports.user', $user), 'label' => 'ce membre', 'align' => 'right'])
                </div>
                <form method="POST" action="{{ route('users.block.toggle', $user) }}" class="px-1 pb-1">
                    @csrf
                    <button class="w-full rounded-xl border {{ $iBlockedThem ? 'border-teal-200 bg-teal-50 text-teal-700' : 'border-gray-200 text-gray-600' }} px-4 py-2.5 text-left text-sm font-semibold">
                        {{ $iBlockedThem ? '✓ Débloquer ce membre' : '🚫 Bloquer ce membre' }}
                    </button>
                </form>
            </div>
        </details>
    </header>

    @if($transactionChatBadge)
        <a href="{{ route('account.transactions.show', $transactionChatBadge) }}" class="flex min-h-11 shrink-0 items-center gap-2 border-b border-teal-100 bg-teal-50 px-4 py-2 text-xs text-teal-900">
            <span aria-hidden="true">🛡️</span>
            <span class="min-w-0 flex-1 truncate"><strong>{{ $transactionStatusLabels[$transactionChatBadge->status] ?? $transactionChatBadge->status }}</strong> · {{ $shippingStatusLabels[$transactionChatBadge->shipping_status] ?? $transactionChatBadge->shipping_status }} · {{ number_format($transactionChatBadge->amount, 2, ',', ' ') }} €</span>
            <span class="shrink-0 font-bold">Voir ›</span>
        </a>
    @endif

    @if(\App\Support\Vacances::enVacances($user))
        {{-- L'autre membre est en vacances : on le dit avant qu'on attende sa réponse. --}}
        <p class="shrink-0 border-b border-amber-100 bg-amber-50 px-4 py-2 text-xs text-amber-900">
            🌴 <strong>{{ $user->name }} est en vacances</strong> jusqu’au {{ \App\Support\Vacances::retour($user) }} : la réponse peut tarder.
        </p>
    @endif

    {{-- Messages : la seule zone qui défile --}}
    <div data-fil class="min-h-0 flex-1 overflow-y-auto overscroll-contain bg-white px-3 py-4">
        @php $jourPrecedent = null; @endphp
        @forelse($messages as $message)
            @php $jour = $message->created_at->toDateString(); @endphp

            @if($jour !== $jourPrecedent)
                @include('account.messages.partials.jour', ['date' => $message->created_at])
                @php $jourPrecedent = $jour; @endphp
            @endif

            @include('account.messages.partials.bulle')
        @empty
            <div data-fil-vide class="flex h-full flex-col items-center justify-center py-16 text-center">
                <span class="grid h-20 w-20 place-items-center rounded-full bg-teal-600 text-3xl font-bold text-white">{{ $initiale }}</span>
                <h2 class="mt-3 text-lg font-bold text-gray-900">{{ $user->name }}</h2>
                <p class="mt-1 text-sm text-gray-500">{{ $hasListing ? 'Envoie un premier message concernant cette annonce.' : 'Envoie un premier message à ce membre.' }}</p>
            </div>
        @endforelse

        @foreach($exchangeProposals as $proposal)
            @php
                $exPhoto = $proposal->photoUrl();
                $exStatus = [
                    'pending' => ['⏳ En attente', 'bg-amber-50 text-amber-800 border-amber-100'],
                    'accepted' => ['✅ Acceptée', 'bg-emerald-50 text-emerald-800 border-emerald-100'],
                    'refused' => ['❌ Refusée', 'bg-red-50 text-red-700 border-red-100'],
                ];
                [$exLabel, $exClass] = $exStatus[$proposal->status] ?? ['—', 'bg-gray-50 text-gray-600 border-gray-100'];
            @endphp
            <div class="my-3 rounded-2xl border border-indigo-100 bg-white p-4 shadow-sm">
                <div class="mb-3 flex items-center justify-between gap-2">
                    <p class="text-xs font-bold uppercase tracking-wide text-indigo-600">🔄 Proposition d'échange</p>
                    <span class="rounded-full border px-2.5 py-0.5 text-xs font-bold {{ $exClass }}">{{ $exLabel }}</span>
                </div>
                <div class="flex gap-3">
                    <div class="h-20 w-20 shrink-0 overflow-hidden rounded-xl bg-gray-100">
                        @if($exPhoto)
                            <img src="{{ $exPhoto }}" class="js-zoomable h-full w-full cursor-zoom-in object-cover" alt="Photo de l'échange">
                        @else
                            <div class="grid h-full w-full place-items-center text-2xl text-gray-300">🔄</div>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <p class="font-bold text-gray-900">{{ $proposal->displayTitle() }}</p>
                        @if($proposal->offered_condition)
                            <p class="text-sm text-gray-500">État : {{ $proposal->offered_condition }}</p>
                        @endif
                        @if($proposal->offered_description)
                            <p class="mt-1 text-sm text-gray-600">{{ $proposal->offered_description }}</p>
                        @endif
                        @if($proposal->message)
                            <p class="mt-1 text-sm italic text-gray-500">« {{ $proposal->message }} »</p>
                        @endif
                        <p class="mt-1 text-xs text-gray-400">Proposé par {{ $proposal->proposer->name ?? 'un membre' }}</p>
                    </div>
                </div>
                @if($proposal->status === 'pending' && $proposal->seller_id === auth()->id())
                    <div class="mt-4 flex gap-2">
                        <form method="POST" action="{{ route('exchange.accept', $proposal) }}">
                            @csrf
                            <button class="rounded-xl bg-teal-600 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-700">Accepter l'échange</button>
                        </form>
                        <form method="POST" action="{{ route('exchange.refuse', $proposal) }}">
                            @csrf
                            <button class="rounded-xl border border-gray-200 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Refuser</button>
                        </form>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- L'autre membre est en train d'écrire (comme Instagram) --}}
    <div data-ecrit class="hidden shrink-0 items-center gap-2 bg-white px-4 pb-2" aria-live="polite">
        <span class="inline-flex items-center gap-1 rounded-3xl rounded-bl-md bg-gray-100 px-3.5 py-2.5" aria-hidden="true">
            <span class="swp-point h-1.5 w-1.5 rounded-full bg-gray-500"></span>
            <span class="swp-point h-1.5 w-1.5 rounded-full bg-gray-500" style="animation-delay:.15s"></span>
            <span class="swp-point h-1.5 w-1.5 rounded-full bg-gray-500" style="animation-delay:.3s"></span>
        </span>
        <span class="text-xs text-gray-500">{{ $user->name }} est en train d’écrire…</span>
    </div>
    <style>
        @keyframes swp-point { 0%, 60%, 100% { opacity: .3; transform: translateY(0); } 30% { opacity: 1; transform: translateY(-3px); } }
        .swp-point { animation: swp-point 1.2s infinite ease-in-out; }
        @media (prefers-reduced-motion: reduce) { .swp-point { animation: none; } }
    </style>

    {{-- Alertes au-dessus de la saisie --}}
    @if(session('error'))
        <div class="shrink-0 border-t border-red-100 bg-red-50 px-4 py-2.5 text-sm text-red-700">{{ session('error') }}</div>
    @endif

    @if($flaggedPayment)
        <div class="shrink-0 border-t border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-900">
            <p class="font-bold">⚠️ Paiement hors plateforme détecté dans cette conversation</p>
            <p class="mt-0.5">Ne validez jamais un lien de paiement reçu par SMS. Privilégiez le <span class="font-semibold">paiement sécurisé Swap'Îles</span> ou les <span class="font-semibold">espèces en main propre</span>.</p>
        </div>
    @endif

    @if(session('moderation_payment_warning'))
        <div class="shrink-0 border-t border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-bold">⚠️ {{ \App\Support\MessageModeration::PAYMENT_WARNING_TITLE }}</p>
            @foreach(\App\Support\MessageModeration::paymentWarningLines() as $line)
                <p class="mt-1">{{ $line }}</p>
            @endforeach
            @if(session('moderation_had_attachment'))
                <p class="mt-2 font-semibold">📎 Ta photo/vidéo n'a pas été conservée — pense à la rajouter avant d'envoyer.</p>
            @endif
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" id="mod-edit" class="rounded-xl border border-amber-400 bg-white px-4 py-2 font-semibold text-amber-800 hover:bg-amber-100">Modifier mon message</button>
                <button type="button" id="mod-send-anyway" class="rounded-xl bg-amber-600 px-4 py-2 font-semibold text-white hover:bg-amber-700">Envoyer quand même</button>
            </div>
        </div>
    @endif

    {{-- Saisie, toujours en bas --}}
    @if($conversationBlocked)
        <div class="shrink-0 border-t border-gray-100 bg-gray-50 p-4 text-center text-sm text-gray-600" style="padding-bottom:max(16px, env(safe-area-inset-bottom))">
            @if($iBlockedThem)
                🚫 Tu as bloqué ce membre. Débloque-le (menu ⋯) pour reprendre la conversation.
            @else
                Vous ne pouvez plus échanger de messages avec ce membre.
            @endif
        </div>
    @else
        <form method="POST" id="compose-form"
              action="{{ $hasListing ? route('account.messages.store', ['listing' => $listing, 'user' => $user]) : route('account.messages.store.general', $user) }}"
              enctype="multipart/form-data"
              class="shrink-0 border-t border-gray-100 bg-white px-2 pt-2" style="padding-bottom:max(8px, env(safe-area-inset-bottom))">
            @csrf
            <input type="hidden" name="moderation_confirm" id="moderation_confirm" value="">
            <input type="hidden" name="reply_to_id" id="reply_to_id" value="{{ old('reply_to_id') }}">

            {{-- Réponses rapides : un appui envoie le message par ce même formulaire
                 (mêmes contrôles, modération et notifications que s'il était tapé). --}}
            @if(! empty($reponsesRapides ?? []))
                <div data-reponses-rapides role="group" aria-label="Réponses rapides"
                     class="-mx-2 mb-2 flex gap-2 overflow-x-auto px-3 py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    @foreach($reponsesRapides as $reponse)
                        <button type="button" data-reponse-rapide="{{ $reponse }}"
                                class="min-h-11 shrink-0 whitespace-nowrap rounded-full border border-teal-600 bg-white px-4 text-sm font-semibold text-teal-700 transition hover:bg-teal-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-1 active:bg-teal-100 disabled:cursor-not-allowed disabled:opacity-50">{{ $reponse }}</button>
                    @endforeach
                </div>
            @endif

            {{-- Réponse en cours (après avoir glissé un message) --}}
            <div data-reponse class="mx-1 mb-2 hidden items-start gap-2 rounded-2xl border-l-4 border-teal-500 bg-gray-50 px-3 py-2">
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-bold text-teal-700">Réponse à <span data-reponse-auteur></span></p>
                    <p data-reponse-extrait class="truncate text-sm text-gray-600"></p>
                </div>
                <button type="button" data-reponse-annuler class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-gray-400 hover:bg-gray-200" aria-label="Annuler la réponse">✕</button>
            </div>

            <div id="attachment-preview" class="mx-1 mb-2 hidden items-center gap-2 rounded-xl bg-gray-50 px-3 py-2 text-sm text-gray-600">
                <span aria-hidden="true">📎</span>
                <span id="attachment-name" class="min-w-0 flex-1 truncate"></span>
                <button type="button" id="attachment-remove" class="font-semibold text-red-600">Retirer</button>
            </div>

            <div class="flex items-end gap-2">
                <label for="attachment" title="Ajouter une photo ou une vidéo (50 Mo max)" aria-label="Ajouter une photo ou une vidéo"
                       class="grid h-11 w-11 shrink-0 cursor-pointer place-items-center rounded-full bg-gray-100 text-xl text-gray-700 hover:bg-gray-200">📷</label>
                <input id="attachment" name="attachment" type="file" accept="image/*,video/*" class="hidden">

                <label for="body" class="sr-only">Message</label>
                <textarea id="body" name="body" rows="1" placeholder="Écrire un message…"
                          class="max-h-32 min-h-11 flex-1 resize-none rounded-3xl border-0 bg-gray-100 px-4 py-2.5 text-base leading-6 outline-none focus:ring-2 focus:ring-teal-100">{{ old('body') }}</textarea>

                <button data-envoyer data-swp-confirme="message" class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-teal-600 text-white transition hover:bg-teal-700 disabled:bg-gray-200 disabled:text-gray-400" aria-label="Envoyer">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor" aria-hidden="true"><path d="M3.4 20.4 21 12 3.4 3.6l-.01 6.53L15 12 3.39 13.87z"/></svg>
                </button>
            </div>
            @error('body')<p class="mx-2 mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            @error('attachment')<p class="mx-2 mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
        </form>
    @endif
</section>

{{-- Lightbox : agrandir les photos au clic --}}
<div id="msg-lightbox" class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/80 p-4" role="dialog" aria-modal="true">
    <button type="button" id="msg-lightbox-close" class="absolute right-4 top-4 grid h-11 w-11 place-items-center rounded-full bg-white/15 text-2xl text-white hover:bg-white/25" aria-label="Fermer">✕</button>
    <img id="msg-lightbox-img" src="" alt="" class="max-h-[90vh] max-w-[95vw] rounded-2xl object-contain shadow-2xl">
</div>

<script>
(function () {
    var ecran = document.querySelector('[data-conversation]');
    if (!ecran) return;
    var fil = ecran.querySelector('[data-fil]');
    var form = document.getElementById('compose-form');
    var body = document.getElementById('body');
    var input = document.getElementById('attachment');
    var envoyer = ecran.querySelector('[data-envoyer]');

    // Plein écran : rien ne défile derrière ; on arrive sur les derniers messages.
    document.documentElement.style.overflow = 'hidden';
    document.addEventListener('turbo:before-render', function () { document.documentElement.style.overflow = ''; }, { once: true });
    function enBas() { fil.scrollTop = fil.scrollHeight; }
    enBas();
    window.addEventListener('load', enBas);

    // Clavier du téléphone : l'écran se cale sur la partie visible.
    var vv = window.visualViewport;
    function ajuster() {
        if (!vv) return;
        ecran.style.height = vv.height + 'px';
        ecran.style.transform = 'translateY(' + vv.offsetTop + 'px)';
    }
    if (vv) { vv.addEventListener('resize', function () { ajuster(); enBas(); }); vv.addEventListener('scroll', ajuster); ajuster(); }

    if (!form) return;

    // Zone de saisie qui grandit avec le texte ; flèche active seulement s'il y a quelque chose.
    function majSaisie() {
        body.style.height = 'auto';
        body.style.height = Math.min(body.scrollHeight, 128) + 'px';
        envoyer.disabled = !body.value.trim() && !(input.files && input.files.length);
    }
    body.addEventListener('input', majSaisie);
    majSaisie();
    body.addEventListener('focus', function () { setTimeout(enBas, 250); });
    // Ordinateur : Entrée envoie, Maj+Entrée va à la ligne.
    body.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !('ontouchstart' in window)) {
            e.preventDefault();
            if (!envoyer.disabled) form.requestSubmit ? form.requestSubmit() : form.submit();
        }
    });
    // Réponses rapides : un appui remplit le champ et envoie par le même
    // formulaire (mêmes contrôles, modération et notifications). Puces
    // désactivées pendant un envoi (pas de double message sur double appui) ;
    // masquées dès qu'on tape un message ou qu'on joint un fichier.
    var rapides = form.querySelector('[data-reponses-rapides]');
    var envoisEnVol = 0;
    function majRapides() {
        if (!rapides || !rapides.isConnected) return;
        rapides.hidden = !!body.value.trim() || !!(input.files && input.files.length);
        rapides.querySelectorAll('[data-reponse-rapide]').forEach(function (p) { p.disabled = envoisEnVol > 0; });
    }
    if (rapides) {
        body.addEventListener('input', majRapides);
        input.addEventListener('change', majRapides);
        document.getElementById('attachment-remove').addEventListener('click', majRapides);
        majRapides();
        // Retour arrière (cache du navigateur) : on réactive les puces.
        window.addEventListener('pageshow', function (e) { if (e.persisted) majRapides(); });
        rapides.querySelectorAll('[data-reponse-rapide]').forEach(function (puce) {
            puce.addEventListener('click', function () {
                if (envoisEnVol > 0 || puce.disabled) return;
                body.value = puce.dataset.reponseRapide;
                majSaisie();
                form.requestSubmit ? form.requestSubmit() : (form.dispatchEvent(new Event('submit', { cancelable: true })) && form.submit());
            });
        });
    }

    // Pièce jointe
    var preview = document.getElementById('attachment-preview');
    var nameEl = document.getElementById('attachment-name');
    function majPieceJointe() {
        var aFichier = !!(input.files && input.files.length);
        nameEl.textContent = aFichier ? input.files[0].name : '';
        preview.classList.toggle('hidden', !aFichier); preview.classList.toggle('flex', aFichier);
        majSaisie();
    }
    input.addEventListener('change', majPieceJointe);
    document.getElementById('attachment-remove').addEventListener('click', function () {
        input.value = '';
        majPieceJointe();
    });

    // --- Répondre à un message (glisser vers la droite, ou ↩ sur ordinateur) ---
    var bandeau = ecran.querySelector('[data-reponse]');
    var champReponse = document.getElementById('reply_to_id');
    function repondreA(ligne, sansFocus) {
        champReponse.value = ligne.dataset.messageId;
        bandeau.querySelector('[data-reponse-auteur]').textContent = ligne.dataset.messageAuteur;
        bandeau.querySelector('[data-reponse-extrait]').textContent = ligne.dataset.messageExtrait || '';
        bandeau.classList.remove('hidden'); bandeau.classList.add('flex');
        if (sansFocus) return;
        body.focus();
        if (navigator.vibrate) navigator.vibrate(8);
    }
    function annulerReponse() {
        champReponse.value = '';
        bandeau.classList.add('hidden'); bandeau.classList.remove('flex');
    }
    bandeau.querySelector('[data-reponse-annuler]').addEventListener('click', annulerReponse);
    if (champReponse.value) {
        var deja = fil.querySelector('[data-message-id="' + champReponse.value + '"]');
        if (deja) repondreA(deja);
    }

    // Gestes sur les messages (répondre, citations) : branchés une seule fois
    // par bulle, et rejoués pour les bulles qui arrivent sans recharger.
    function brancherMessages() {
    fil.querySelectorAll('[data-message-id]:not([data-swp-branche])').forEach(function (ligne) {
        ligne.setAttribute('data-swp-branche', '');
        ligne.querySelectorAll('[data-repondre]').forEach(function (b) {
            b.addEventListener('click', function () { repondreA(ligne); });
        });

        var bulle = ligne.querySelector('[data-bulle]');
        var fleche = ligne.querySelector('[data-fleche-reponse]');
        var x0 = 0, y0 = 0, dx = 0, actif = false, decide = false;
        ligne.addEventListener('touchstart', function (e) {
            x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; dx = 0; actif = false; decide = false;
            bulle.style.transition = 'none';
        }, { passive: true });
        ligne.addEventListener('touchmove', function (e) {
            var mx = e.touches[0].clientX - x0, my = e.touches[0].clientY - y0;
            if (!decide && (Math.abs(mx) > 8 || Math.abs(my) > 8)) { decide = true; actif = mx > 0 && Math.abs(mx) > Math.abs(my); }
            if (!actif) return;
            dx = Math.max(0, Math.min(mx, 90));
            bulle.style.transform = 'translateX(' + dx + 'px)';
            fleche.style.opacity = Math.min(1, dx / 60);
        }, { passive: true });
        ligne.addEventListener('touchend', function () {
            bulle.style.transition = 'transform .2s';
            bulle.style.transform = '';
            fleche.style.opacity = 0;
            if (actif && dx > 60) repondreA(ligne);
            actif = false;
        });

        // Toucher une citation : on remonte au message d'origine, mis en surbrillance.
        ligne.querySelectorAll('[data-aller-a]').forEach(function (b) {
            b.addEventListener('click', function () {
                var cible = fil.querySelector('[data-message-id="' + b.dataset.allerA + '"] [data-bulle]');
                if (!cible) return;
                cible.scrollIntoView({ behavior: 'smooth', block: 'center' });
                cible.animate([{ opacity: .35 }, { opacity: 1 }], { duration: 700, iterations: 2 });
            });
        });
    });
    }
    brancherMessages();

    // --- En direct : nouveaux messages et « en train d'écrire » ---
    // Toutes les 4 secondes tant que la conversation est à l'écran ; arrêt dès
    // que l'on quitte la page ou que l'appli passe en arrière-plan.
    var signal = window.swpPage ? window.swpPage() : null;
    var bulleEcrit = ecran.querySelector('[data-ecrit]');
    var dernier = parseInt(ecran.dataset.dernier || '0', 10);
    var enCours = false, minuteur = null, finie = false, aRafraichir = false;
    // Messages envoyés depuis cette page (id → bulle) : jamais perdus ni
    // doublés quand le fil est relu depuis le serveur.
    var envoyes = {};

    function presDuBas() { return fil.scrollHeight - fil.scrollTop - fil.clientHeight < 160; }

    function noterDernier(id) {
        if (id > dernier) { dernier = id; ecran.dataset.dernier = String(id); }
    }

    /** Place une bulle confirmée à sa place (ordre des numéros de message). */
    function placerSelonId(noeud, id) {
        var lignes = fil.querySelectorAll('[data-message-id]');
        for (var i = 0; i < lignes.length; i++) {
            if (parseInt(lignes[i].dataset.messageId, 10) > id) { fil.insertBefore(noeud, lignes[i]); return; }
        }
        var premierEnvoi = fil.querySelector('[data-envoi-en-cours]');
        premierEnvoi ? fil.insertBefore(noeud, premierEnvoi) : fil.appendChild(noeud);
    }

    function rafraichirFil() {
        // La page elle-même, rendue par le serveur : mêmes bulles, mêmes offres.
        return fetch(window.location.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Swp-Rafraichir': '1' } })
            .then(function (r) { return r.ok ? r.text() : null; })
            .then(function (html) {
                if (!html || finie) return;
                // Un envoi est parti entre-temps : on relira après sa réponse.
                if (envoisEnVol > 0) { aRafraichir = true; return; }
                var neuf = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-fil]');
                if (!neuf) return;
                var enBasAvant = presDuBas();
                var enEchec = Array.prototype.slice.call(fil.querySelectorAll('[data-envoi-en-cours]'));
                fil.innerHTML = neuf.innerHTML;
                // Dédoublonnage par numéro : un message envoyé d'ici que le
                // serveur ne renvoyait pas encore est remis à sa place.
                Object.keys(envoyes).forEach(function (id) {
                    if (fil.querySelector('[data-message-id="' + id + '"]')) { delete envoyes[id]; return; }
                    var vide = fil.querySelector('[data-fil-vide]');
                    if (vide) vide.remove();
                    placerSelonId(envoyes[id], parseInt(id, 10));
                });
                enEchec.forEach(function (n) { fil.appendChild(n); });
                brancherMessages();
                if (enBasAvant) enBas();
            });
    }

    function verifier() {
        if (finie || enCours || document.visibilityState !== 'visible') return;
        enCours = true;
        fetch(ecran.dataset.etatUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (etat) {
                if (!etat || finie) return;
                bulleEcrit.classList.toggle('hidden', !etat.ecrit);
                bulleEcrit.classList.toggle('flex', !!etat.ecrit);
                if (etat.ecrit && presDuBas()) enBas();
                if (etat.dernier > dernier) {
                    // Envoi en cours : le message arrive par sa propre réponse,
                    // on relira le fil au prochain passage.
                    if (envoisEnVol > 0) return;
                    dernier = etat.dernier;
                    bulleEcrit.classList.add('hidden'); bulleEcrit.classList.remove('flex');
                    return rafraichirFil();
                }
            })
            .catch(function () {})
            .then(function () { enCours = false; });
    }

    function arreter() { finie = true; clearInterval(minuteur); }
    minuteur = setInterval(verifier, 4000);
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') verifier(); }, signal ? { signal: signal } : undefined);
    if (signal) signal.addEventListener('abort', arreter);
    window.addEventListener('pagehide', arreter, { once: true });

    // --- Envoi instantané (sans recharger la page) ---
    // La bulle « envoi… » apparaît tout de suite, la saisie est vidée et garde
    // le focus (le clavier reste ouvert), puis le serveur renvoie la bulle
    // définitive (même gabarit que la page). Erreur : bulle rouge, texte remis
    // dans la saisie, bouton « Réessayer ». Les envois partent un par un, dans
    // l'ordre. Sans JavaScript, le formulaire reste un envoi classique.
    var file = Promise.resolve();
    var echecs = []; // envois refusés, en attente de « Réessayer »

    function jetonCsrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        var champ = form.querySelector('input[name="_token"]');
        return (meta && meta.content) || (champ && champ.value) || '';
    }
    function poserJeton(j) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', j);
        document.querySelectorAll('input[name="_token"]').forEach(function (c) { c.value = j; });
    }

    function poster(donnees, deuxiemeEssai) {
        donnees.set('_token', jetonCsrf());
        return fetch(form.action, {
            method: 'POST',
            body: donnees,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': jetonCsrf() },
        }).then(function (r) {
            return r.json().catch(function () { return null; }).then(function (d) {
                // Page restée ouverte longtemps : jeton neuf, un seul nouvel essai.
                if (r.status === 419 && d && d.jeton && !deuxiemeEssai) { poserJeton(d.jeton); return poster(donnees, true); }
                return { statut: r.status, ok: r.ok, data: d };
            });
        });
    }

    function texteErreur(rep) {
        if (!rep) return 'Pas de connexion, réessaie';
        var d = rep.data || {};
        if (d.erreur) return d.erreur;
        if (rep.statut === 401) return 'Connecte-toi pour continuer';
        if (rep.statut === 403) return 'Impossible d’envoyer ce message dans cette conversation.';
        if (rep.statut === 419) return 'Page expirée, recharge-la';
        if (rep.statut === 429) return 'Doucement… tu envoies beaucoup de messages, réessaie dans un instant';
        if (rep.statut === 413) return 'Fichier trop lourd (50 Mo maximum).';
        return 'Le serveur n’a pas répondu, réessaie';
    }

    function libererUrl(ligne) {
        if (ligne && ligne._swpUrl) { var u = ligne._swpUrl; ligne._swpUrl = null; setTimeout(function () { URL.revokeObjectURL(u); }, 4000); }
    }

    /** Remet le message dans la saisie (si elle est libre) pour le corriger ou le renvoyer. */
    function remettreDansSaisie(envoi) {
        if (!body.value.trim() && envoi.texte) { body.value = envoi.texte; envoi.remis = true; }
        if (envoi.fichier && !(input.files && input.files.length) && window.DataTransfer) {
            try { var dt = new DataTransfer(); dt.items.add(envoi.fichier); input.files = dt.files; envoi.fichierRemis = true; } catch (x) { /* navigateur ancien */ }
        }
        if (envoi.reponse && !champReponse.value) {
            var cite = fil.querySelector('[data-message-id="' + envoi.reponse + '"]');
            if (cite) repondreA(cite, true);
        }
        majPieceJointe();
        majRapides();
    }
    /** Réessai depuis la bulle : la saisie ne garde pas un double du même message. */
    function reprendreDeSaisie(envoi) {
        if (envoi.remis && body.value === envoi.texte) body.value = '';
        if (envoi.fichierRemis && input.files && input.files[0] === envoi.fichier) input.value = '';
        if (envoi.reponse && champReponse.value === String(envoi.reponse)) annulerReponse();
        envoi.remis = envoi.fichierRemis = false;
        majPieceJointe();
        majRapides();
    }

    function reussite(envoi, d) {
        var id = parseInt(d.id, 10);
        noterDernier(id);
        if (fil.querySelector('[data-message-id="' + id + '"]')) {
            // Déjà arrivé par la relecture du fil : pas de doublon.
            envoi.ligne.remove();
        } else {
            var modele = document.createElement('template');
            modele.innerHTML = d.html;
            var bulleServeur = modele.content.querySelector('[data-message-id]');
            if (d.separateur && !fil.querySelector('[data-jour="' + d.jour + '"]')) {
                var sep = document.createElement('template');
                sep.innerHTML = d.separateur;
                fil.insertBefore(sep.content, envoi.ligne);
            }
            envoi.ligne.replaceWith(modele.content);
            if (bulleServeur) envoyes[id] = bulleServeur;
        }
        libererUrl(envoi.ligne);
        var vide = fil.querySelector('[data-fil-vide]');
        if (vide) vide.remove();
        brancherMessages();
        // Conversation lancée : plus de réponses rapides.
        if (rapides && d.reponses_rapides === false) { rapides.remove(); rapides = null; }
        if (envoi.enBas) enBas();
    }

    function echec(envoi, rep) {
        var O = window.swpOptimiste;
        var d = (rep && rep.data) || {};
        remettreDansSaisie(envoi);
        if (echecs.indexOf(envoi) < 0) echecs.push(envoi);
        var actions;
        if (d.moderation === 'paiement') {
            actions = [
                { libelle: 'Modifier mon message', action: function () { echecs = echecs.filter(function (x) { return x !== envoi; }); envoi.ligne.remove(); libererUrl(envoi.ligne); body.focus(); } },
                { libelle: 'Envoyer quand même', principal: true, action: function () { envoi.donnees.set('moderation_confirm', '1'); reprendreDeSaisie(envoi); lancer(envoi); } },
            ];
        } else {
            actions = [{ libelle: 'Réessayer', principal: true, action: function () { reprendreDeSaisie(envoi); lancer(envoi); } }];
        }
        O.etatBulleMessage(envoi.ligne, 'erreur', {
            message: d.moderation === 'paiement' ? '⚠️ ' + texteErreur(rep) : texteErreur(rep),
            lignes: d.lignes || [],
            actions: actions,
        });
        if (presDuBas() || envoi.enBas) enBas();
    }

    function lancer(envoi) {
        echecs = echecs.filter(function (x) { return x !== envoi; });
        envoisEnVol++;
        majRapides();
        window.swpOptimiste.etatBulleMessage(envoi.ligne, 'envoi');
        file = file.then(function () {
            return poster(envoi.donnees).then(function (rep) {
                if (rep.ok && rep.data && rep.data.id && rep.data.html) reussite(envoi, rep.data);
                else echec(envoi, rep);
            }, function () { echec(envoi, null); });
        }).catch(function () {}).then(function () {
            envoisEnVol--;
            majRapides();
            if (envoisEnVol === 0 && aRafraichir) { aRafraichir = false; rafraichirFil(); }
        });
    }

    // Toucher la flèche n'enlève pas le focus de la saisie (clavier gardé ouvert).
    envoyer.addEventListener('mousedown', function (e) { e.preventDefault(); });

    form.addEventListener('submit', function (e) {
        var O = window.swpOptimiste;
        // Pas d'envoi en arrière-plan possible : envoi classique, comme avant.
        if (!window.fetch || !window.FormData || !O || !O.bulleMessage || document.getElementById('moderation_confirm').value) {
            envoyer.disabled = true;
            if (rapides) rapides.querySelectorAll('[data-reponse-rapide]').forEach(function (p) { p.disabled = true; });
            return;
        }
        e.preventDefault();

        var texte = body.value;
        var fichier = input.files && input.files.length ? input.files[0] : null;
        if (!texte.trim() && !fichier) return;

        var envoi = {
            donnees: new FormData(form),
            texte: texte,
            fichier: fichier,
            reponse: champReponse.value ? parseInt(champReponse.value, 10) : null,
            enBas: true,
        };
        var avaitFocus = document.activeElement === body;
        // Le message refusé, remis dans la saisie puis renvoyé tel quel : on
        // retire l'ancienne bulle rouge (pas deux fois le même message).
        echecs = echecs.filter(function (x) {
            if (x.remis && x.texte === texte && x.ligne.isConnected) { x.ligne.remove(); libererUrl(x.ligne); return false; }
            return true;
        });

        // 1) La bulle apparaît tout de suite…
        envoi.ligne = O.bulleMessage({ texte: texte, fichier: fichier });
        var vide = fil.querySelector('[data-fil-vide]');
        if (vide) vide.remove();
        fil.appendChild(envoi.ligne);
        enBas();
        O.entreeBulle(envoi.ligne);

        // 2) …la saisie est vidée et garde le focus…
        body.value = '';
        input.value = '';
        annulerReponse();
        majPieceJointe();
        majRapides();
        if (avaitFocus) body.focus();

        // 3) …et le message part en arrière-plan.
        lancer(envoi);
    });

    // « Je suis en train d'écrire » : prévenu au plus toutes les 3 secondes.
    var dernierEcrit = 0;
    body.addEventListener('input', function () {
        if (!body.value.trim() || Date.now() - dernierEcrit < 3000) return;
        dernierEcrit = Date.now();
        var jeton = document.querySelector('meta[name="csrf-token"]');
        fetch(ecran.dataset.ecritUrl, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': jeton ? jeton.content : '', 'X-Requested-With': 'XMLHttpRequest' } }).catch(function () {});
    });

    // Modération : « Modifier » recentre le champ, « Envoyer quand même »
    // renvoie le formulaire avec la confirmation.
    var modEdit = document.getElementById('mod-edit');
    var modSend = document.getElementById('mod-send-anyway');
    modEdit && modEdit.addEventListener('click', function () { body.focus(); });
    modSend && modSend.addEventListener('click', function () {
        document.getElementById('moderation_confirm').value = '1';
        form.submit();
    });
})();

(function () {
    var box = document.getElementById('msg-lightbox');
    var img = document.getElementById('msg-lightbox-img');
    var closeBtn = document.getElementById('msg-lightbox-close');
    if (!box || !img) return;
    function open(src) { img.src = src; box.classList.remove('hidden'); box.classList.add('flex'); }
    function close() { box.classList.add('hidden'); box.classList.remove('flex'); img.src = ''; }
    document.addEventListener('click', function (e) {
        var zoomable = e.target.closest('.js-zoomable');
        if (zoomable && zoomable.tagName === 'IMG') { e.preventDefault(); open(zoomable.currentSrc || zoomable.src); }
    }, { signal: window.swpPage ? window.swpPage() : undefined });
    box.addEventListener('click', function (e) {
        if (e.target === box || e.target === closeBtn || closeBtn.contains(e.target)) close();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); }, { signal: window.swpPage ? window.swpPage() : undefined });
})();
</script>
@endsection
