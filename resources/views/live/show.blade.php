@extends('layouts.app')

@section('title', $live->titre . ' — Live Swap\'Îles')
@section('meta_description', ($live->enDirect() ? '🔴 En direct : ' : '') . ($live->vendeur->name ?? 'Un vendeur') . ' présente ses articles en vidéo sur Swap\'Îles.')
@section('og_image', $live->articles->first()?->images->sortBy('order')->first()?->url ?? asset('images/logo.png'))

@push('head')
    @if(! $estVendeur && $live->enDirect() && request()->header('X-Swp-Mini-Live') === '1')
        {{-- Retour depuis le mini-lecteur (resources/js/mini-live.js) : la page
             est ouverte par Turbo pour reprendre la connexion vidéo telle
             quelle. Jamais gardée en mémoire (elle serait périmée). --}}
        <meta name="turbo-cache-control" content="no-cache">
    @else
        {{-- Page chargée en entier (pas par Turbo) : le lecteur vidéo démarre
             toujours, et la caméra/le micro sont autorisés pour cette page. --}}
        <meta name="turbo-visit-control" content="reload">
    @endif
@endpush

@section('content')
@php
    $etatInitial = \App\Support\LiveService::etat($live, auth()->user());
    $vendeurNom = $live->vendeur->name ?? 'Vendeur';
    $termine = $live->statut === 'termine';
    // Remise des articles gagnés (rendez-vous, point relais, livraison du vendeur).
    // Enchères en test : réservées aux comptes autorisés.
    $encheresOk = \App\Support\LiveAcces::encheres(auth()->user());
    $remiseModes = \App\Support\LiveRemise::modes($live);
    $remiseResume = \App\Support\LiveRemise::resume($live);
    $remisePoints = isset($remiseModes['relais']) ? \App\Support\LiveRemise::pointsRelais($live) : collect();
    $remiseChoix = \App\Support\LiveRemise::choix($live, auth()->user());
    // Replay : visible par le vendeur, et par tous une fois publié.
    $replay = $termine && $live->replayUrl() && ($estVendeur || $live->replayPublie()) ? $live->replayUrl() : null;
    // Lien partagé : « ?de= » permet de saluer l'arrivée de l'invité dans le chat.
    $lienPartage = route('live.show', $live) . (auth()->check() && $live->enDirect() ? '?de=' . auth()->id() : '');
    $textePartage = match (true) {
        $live->enDirect() => '🔴 ' . $vendeurNom . ' est en live sur Swap\'Îles : « ' . $live->titre . ' ». Viens voir !',
        $termine => '🎬 Revois le live de ' . $vendeurNom . ' sur Swap\'Îles : « ' . $live->titre . ' »',
        default => '📅 Live de ' . $vendeurNom . ' sur Swap\'Îles' . ($live->debut_prevu_at ? ' ' . $live->debut_prevu_at->locale('fr')->translatedFormat('l j F à H\hi') : '') . ' : « ' . $live->titre . ' »',
    };
@endphp
<style>
    @keyframes swp-coeur {
        0%   { transform: translate(0, 0) scale(.6); opacity: 0; }
        12%  { opacity: 1; transform: translate(calc(var(--dx) * .2), -40px) scale(1.15); }
        100% { transform: translate(var(--dx), -320px) scale(.9) rotate(var(--rot)); opacity: 0; }
    }
    .swp-coeur { position: absolute; bottom: 0; right: 14px; font-size: 30px; pointer-events: none;
        animation: swp-coeur var(--duree, 2.2s) ease-out forwards; will-change: transform, opacity; }
    [data-chat] { -webkit-mask-image: linear-gradient(to bottom, transparent 0, #000 28%); mask-image: linear-gradient(to bottom, transparent 0, #000 28%); }
    [data-chat]::-webkit-scrollbar { display: none; }
</style>

<section class="fixed inset-0 z-[60] flex justify-center bg-black text-white lg:bg-gray-950 lg:py-4"
         style="height:100dvh"
         data-live="{{ $live->id }}"
         data-etat-url="{{ route('live.etat', $live, false) }}"
         data-jeton-url="{{ route('live.jeton', $live, false) }}"
         data-message-url="{{ auth()->check() ? route('live.message', $live, false) : '' }}"
         data-coeur-url="{{ route('live.coeur', $live, false) }}"
         data-statut="{{ $live->statut }}"
         data-replay="{{ $replay ? '1' : '0' }}"
         data-partage-url="{{ $lienPartage }}"
         data-partage-texte="{{ $textePartage }}"
         data-enregistrer-url="{{ $estVendeur ? route('live.enregistrer', $live, false) : '' }}"
         data-acheter-base="{{ url('/live/' . $live->id . '/acheter') }}"
         data-coeurs-initial="{{ (int) $live->coeurs }}"
         data-enchere-base="{{ url('/live/' . $live->id . '/encheres') }}"
         data-pre-base="{{ url('/live/' . $live->id . '/articles') }}"
         data-carte-preparer="{{ auth()->check() ? route('live.enchere.carte.preparer', [], false) : '' }}"
         data-carte-confirmer="{{ auth()->check() ? route('live.enchere.carte.confirmer', [], false) : '' }}"
         data-remise-url="{{ auth()->check() ? route('live.remise', $live, false) : '' }}"
         data-cadeau-base="{{ url('/live/' . $live->id . '/cadeaux') }}"
         data-achat-base="{{ url('/live/' . $live->id . '/acheter') }}"
         data-conditions-url="{{ auth()->check() ? route('live.enchere.conditions', [], false) : '' }}"
         data-connexion-url="{{ route('login') }}"
         data-moi="{{ auth()->user()?->name }}"
         data-vendeur="{{ $estVendeur ? '1' : '0' }}"
         @if(! $estVendeur && $live->enDirect()) data-mini="1" data-mini-nom="{{ $vendeurNom }}" @endif>

    <div class="relative h-full w-full max-w-[480px] overflow-hidden bg-gray-900 lg:rounded-3xl lg:shadow-2xl">

        {{-- Vidéo plein écran --}}
        <video data-video playsinline autoplay muted class="absolute inset-0 hidden h-full w-full object-cover"></video>
        @if($replay)
            {{-- Replay plein écran : le chat, les cœurs et l'article présenté
                 réapparaissent au moment où ils sont arrivés pendant le live. --}}
            <video data-replay-video src="{{ $replay }}" playsinline preload="metadata" class="absolute inset-0 z-[5] h-full w-full bg-black object-cover"></video>
            <button type="button" data-replay-play class="absolute left-1/2 top-1/2 z-20 grid h-20 w-20 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full bg-black/50 pl-1 text-4xl text-white backdrop-blur active:scale-95" aria-label="Lire le replay">▶</button>
            <p data-replay-erreur class="absolute inset-x-6 top-1/2 z-20 hidden -translate-y-1/2 rounded-2xl bg-black/70 p-4 text-center text-sm font-semibold text-white">Le replay est en cours de préparation. Reviens dans quelques minutes 🎬</p>
            <script type="application/json" data-replay-donnees>@json(\App\Support\LiveService::donneesReplay($live))</script>
        @endif

        {{-- Écran d'attente (avant / pendant la connexion / après) --}}
        <div data-zone-video class="absolute inset-0 flex flex-col items-center justify-center px-8 pb-[34vh] pt-24 text-center">
            @if($etatInitial['epingle']['photo'] ?? null)
                <img src="{{ $etatInitial['epingle']['photo'] }}" alt="" class="absolute inset-0 h-full w-full scale-110 object-cover opacity-30 blur-2xl">
            @endif
            <div class="relative">
                @if($termine)
                    <p class="text-6xl">🌴</p>
                    <p class="mt-4 text-xl font-extrabold">Ce live est terminé</p>
                    <a href="{{ route('live.index') }}" class="mt-6 inline-block rounded-full bg-white px-6 py-3 text-sm font-extrabold text-gray-900">Voir les autres lives</a>
                @elseif(! $live->enDirect())
                    <p class="text-6xl">📅</p>
                    <p class="mt-4 text-xl font-extrabold">Le live n’a pas encore commencé</p>
                    @if($live->debut_prevu_at)<p class="mt-1 text-sm text-white/70">Prévu {{ $live->debut_prevu_at->locale('fr')->translatedFormat('l j F à H\hi') }}</p>@endif
                    @if($estVendeur)
                        <p class="mt-3 text-sm font-semibold text-white/85">🔔 {{ $nbInscrits }} personne{{ $nbInscrits > 1 ? 's' : '' }} {{ $nbInscrits > 1 ? 'seront prévenues' : 'sera prévenue' }} au démarrage</p>
                        <form method="POST" action="{{ route('live.demarrer', $live) }}" class="mt-6">@csrf
                            <button class="rounded-full bg-red-600 px-8 py-4 text-base font-extrabold text-white shadow-lg shadow-red-900/40 active:scale-95">🔴 Démarrer le live</button>
                        </form>
                    @else
                        @auth
                            <form method="POST" action="{{ route('live.rappel', $live) }}" class="mt-6">@csrf
                                @if($inscrit)
                                    <button class="rounded-full bg-white/15 px-7 py-3.5 text-base font-extrabold ring-1 ring-white/50">✅ Vous serez prévenu</button>
                                    <p class="mt-2 text-xs text-white/70">Appuyez à nouveau pour annuler</p>
                                @else
                                    <button class="rounded-full bg-white px-7 py-3.5 text-base font-extrabold text-gray-900 shadow-lg active:scale-95">🔔 Me prévenir</button>
                                    <p class="mt-2 text-xs text-white/70">Notification 15 min avant et au début du live</p>
                                @endif
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="mt-6 inline-block rounded-full bg-white px-7 py-3.5 text-base font-extrabold text-gray-900">🔔 Me prévenir</a>
                        @endauth
                    @endif
                @elseif($estVendeur)
                    {{-- Au-dessus du fil du chat (z-30) : rien ne doit recouvrir « Activer ma caméra ». --}}
                    <div data-attente-camera class="relative z-30">
                    <p class="text-6xl">📹</p>
                    <p class="mt-4 text-xl font-extrabold">Vos spectateurs vous attendent</p>
                    <button type="button" data-camera class="mt-6 min-h-14 rounded-full bg-red-600 px-8 py-4 text-base font-extrabold text-white shadow-lg shadow-red-900/40 active:scale-95">Activer ma caméra</button>
                    </div>
                @else
                    <span class="mx-auto block h-12 w-12 animate-spin rounded-full border-4 border-white/20 border-t-white" data-video-roue></span>
                    <p class="mt-4 text-base font-bold drop-shadow" data-video-message>Connexion au direct…</p>
                @endif
            </div>
        </div>

        <button type="button" data-son class="absolute inset-x-0 top-1/2 z-20 mx-auto hidden w-max -translate-y-1/2 rounded-full bg-white px-6 py-3 text-sm font-extrabold text-gray-900 shadow-xl">🔊 Activer le son</button>

        {{-- Haut : vendeur, titre, direct, spectateurs, fermer --}}
        <div class="absolute inset-x-0 top-0 z-10 bg-gradient-to-b from-black/70 via-black/30 to-transparent px-3 pb-10" style="padding-top:max(12px, env(safe-area-inset-top))">
            <div class="flex items-center gap-2.5">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-teal-600 text-base font-extrabold ring-2 ring-white/80">{{ mb_strtoupper(mb_substr($vendeurNom, 0, 1)) }}</span>
                <div class="min-w-0 flex-1 leading-tight">
                    <p class="truncate text-sm font-extrabold drop-shadow">{{ $vendeurNom }}@if(\App\Support\VendeurFondateur::est($live->vendeur)) <span class="ml-0.5 rounded-full bg-amber-300 px-1.5 py-px text-[10px] font-extrabold text-amber-950" title="Vendeur fondateur">🌟 Fondateur</span>@endif</p>
                    <p class="truncate text-xs text-white/85 drop-shadow">{{ $live->titre }}</p>
                </div>
                <span data-pastille-statut class="shrink-0 rounded-md px-2 py-1 text-[11px] font-extrabold tracking-wide {{ $live->enDirect() ? 'bg-red-600 text-white' : 'bg-white/90 text-gray-800' }}">
                    {{ $live->enDirect() ? 'LIVE' : ($replay ? '▶ REPLAY' : \App\Models\LiveSession::STATUTS[$live->statut]) }}
                </span>
                <span class="shrink-0 rounded-md bg-black/40 px-2 py-1 text-[11px] font-bold">👁 <span data-spectateurs>{{ $etatInitial['spectateurs'] }}</span></span>
                <a href="{{ route('live.index') }}" data-quitter-live class="-my-0.5 grid h-11 w-11 shrink-0 place-items-center rounded-full bg-black/40 text-lg font-bold" aria-label="Quitter le live">✕</a>
            </div>

            @unless(config('live.ouvert_a_tous'))
                <p class="mt-2 w-max rounded-full bg-amber-400/90 px-2.5 py-0.5 text-[11px] font-bold text-amber-950">🧪 Test : visible seulement par vous</p>
            @endunless
            @if(session('status'))
                <p class="mt-2 rounded-xl bg-white/95 px-3 py-2 text-sm font-semibold text-gray-900" role="status">{{ session('status') }}</p>
            @endif
            @if($estVendeur && $live->enDirect())
                <div class="mt-2 flex items-center gap-2">
                    <form method="POST" action="{{ route('live.terminer', $live) }}" data-confirmer="Terminer le live pour tout le monde ?" data-confirmer-oui="Terminer le live">@csrf
                        <button class="inline-flex min-h-[44px] items-center rounded-full bg-black/50 px-4 text-sm font-bold ring-1 ring-white/40">⏹ Terminer le live</button>
                    </form>
                    <span data-rec class="{{ $live->enregistrement_id ? '' : 'hidden' }} rounded-full bg-black/50 px-2.5 py-1 text-[11px] font-extrabold text-red-400">⏺ Enregistré</span>
                </div>
            @endif
            @if($estVendeur && $termine)
                <div class="mt-3 rounded-2xl bg-white p-3 text-gray-900 shadow-xl">
                    @if($live->replay_supprime_at)
                        <p class="text-sm font-extrabold">Live terminé 🌴</p>
                        <p class="mt-0.5 text-xs text-gray-600">Le replay a été supprimé définitivement.</p>
                    @elseif($live->replayUrl() && ! $live->replayPublie())
                        <p class="text-sm font-extrabold">🎬 Garder le replay de votre live ?</p>
                        <p class="mt-0.5 text-xs text-gray-600"><b>Oui</b> : il reste sur votre profil, vos articles continuent d’être vus. <b>Non</b> : la vidéo est supprimée définitivement.</p>
                        <div class="mt-2.5 flex gap-2">
                            <form method="POST" action="{{ route('live.replay', $live) }}" class="flex-1">@csrf
                                <input type="hidden" name="publier" value="1">
                                <button class="w-full rounded-xl bg-teal-600 px-3 py-2.5 text-sm font-extrabold text-white">✅ Oui, le publier</button>
                            </form>
                            <form method="POST" action="{{ route('live.replay.supprimer', $live) }}" class="flex-1" data-confirmer="Supprimer définitivement le replay ?" data-confirmer-oui="Supprimer">@csrf
                                <button class="w-full rounded-xl border border-gray-300 px-3 py-2.5 text-sm font-extrabold text-gray-700">🗑 Non, supprimer</button>
                            </form>
                        </div>
                    @elseif($live->replayPublie())
                        <p class="text-sm font-extrabold">✅ Replay publié sur votre profil</p>
                        <p class="mt-0.5 text-xs text-gray-600">Il y reste tant que vous ne le supprimez pas. La vidéo peut mettre quelques minutes à être prête.</p>
                        <div class="mt-2.5 flex items-center gap-2">
                            <button type="button" data-partager class="flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-gray-900 px-4 py-2.5 text-sm font-extrabold text-white"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true"><path d="M13 5.5V2l9 8-9 8v-3.6c-5.6 0-9.4 1.7-12 5.6 1-5.6 4.3-11.2 12-14.5Z"/></svg> Partager le replay</button>
                            <form method="POST" action="{{ route('live.replay.supprimer', $live) }}" data-confirmer="Supprimer définitivement le replay ? Il disparaîtra de votre profil." data-confirmer-oui="Supprimer">@csrf
                                <button class="rounded-xl border border-gray-300 px-3 py-2.5 text-sm font-bold text-gray-600" aria-label="Supprimer le replay">🗑</button>
                            </form>
                        </div>
                    @else
                        <p class="text-sm font-extrabold">Live terminé 🌴</p>
                        <p class="mt-0.5 text-xs text-gray-600">Ce live n’a pas été enregistré, il n’y a donc pas de replay.</p>
                    @endif
                </div>
            @endif
        </div>

        {{-- Cœurs qui s'envolent --}}
        <div data-coeurs-zone class="pointer-events-none absolute bottom-48 right-1 z-10 h-80 w-24" aria-hidden="true"></div>

        {{-- Colonne de droite --}}
        <div class="absolute right-2 z-20 flex flex-col items-center gap-4" style="bottom:calc(150px + env(safe-area-inset-bottom))">
            @if($estVendeur && $live->enDirect())
                <div data-outils-camera class="hidden flex-col items-center gap-4">
                    <button type="button" data-retourner class="grid h-12 w-12 place-items-center rounded-full bg-black/45 text-xl active:scale-90" aria-label="Changer de caméra">🔄</button>
                    <button type="button" data-micro class="grid h-12 w-12 place-items-center rounded-full bg-black/45 text-xl active:scale-90" aria-label="Couper le micro">🎙️</button>
                </div>
            @endif
            <button type="button" data-partager class="grid h-12 w-12 place-items-center rounded-full bg-black/45 text-xl active:scale-90" aria-label="Partager le live"><svg viewBox="0 0 24 24" class="h-6 w-6" fill="currentColor" aria-hidden="true"><path d="M13 5.5V2l9 8-9 8v-3.6c-5.6 0-9.4 1.7-12 5.6 1-5.6 4.3-11.2 12-14.5Z"/></svg></button>
            @if($estVendeur && $live->enDirect() && $encheresOk)
                <button type="button" data-ouvrir-cadeau class="grid h-12 w-12 place-items-center rounded-full bg-fuchsia-600/90 text-xl shadow-lg active:scale-90" aria-label="Offrir un cadeau">🎁</button>
            @endif
            @php $nbArticles = $estVendeur ? $live->articles->count() : count($etatInitial['articles']); @endphp
            <button type="button" data-ouvrir-articles class="relative grid h-12 w-12 place-items-center rounded-full bg-black/45 text-xl transition active:scale-90" aria-label="Voir les articles du live">
                🛍️
                <span data-nb-articles class="{{ $nbArticles ? '' : 'hidden' }} absolute -right-1 -top-1 grid h-5 min-w-5 place-items-center rounded-full bg-teal-500 px-1 text-[10px] font-extrabold">{{ $nbArticles }}</span>
            </button>
            @unless($termine)
                <button type="button" data-coeur class="grid h-14 w-14 place-items-center rounded-full bg-black/45 text-3xl active:scale-90" aria-label="Envoyer un cœur">❤️</button>
            @endunless
        </div>

        {{-- Bas : chat, article mis en avant, saisie --}}
        <div class="absolute inset-x-0 bottom-0 z-10 bg-gradient-to-t from-black/80 via-black/40 to-transparent px-3 pt-16" style="padding-bottom:max(12px, env(safe-area-inset-bottom))">
            <div data-chat class="{{ $estVendeur && $live->enDirect() ? 'hidden' : '' }} mb-2 max-h-[30vh] w-[78%] space-y-1.5 overflow-y-auto overscroll-contain pt-10 text-sm" aria-live="polite"></div>

            @if($replay)
                <div data-replay-epingle class="mb-2 mr-16 hidden rounded-2xl bg-white p-2 text-gray-900 shadow-xl">
                    <div class="flex items-center gap-2.5">
                        <img data-replay-photo src="" alt="" class="h-14 w-14 shrink-0 rounded-xl bg-gray-100 object-cover">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-extrabold text-red-600">📌 Présenté à ce moment</p>
                            <p data-replay-titre class="truncate text-sm font-bold"></p>
                            <p data-replay-prix class="text-base font-extrabold"></p>
                        </div>
                        <a data-replay-lien href="#" class="shrink-0 rounded-xl bg-teal-600 px-3.5 py-3 text-sm font-extrabold text-white active:scale-95">Voir</a>
                    </div>
                </div>
                <div class="mr-16 flex items-center gap-2 text-xs font-semibold tabular-nums text-white">
                    <span data-replay-temps>0:00</span>
                    <input type="range" data-replay-barre min="0" max="1000" value="0" class="h-1 min-w-0 flex-1 accent-teal-400" aria-label="Avancer dans le replay">
                    <span data-replay-duree>0:00</span>
                </div>
            @endif

            @if(! $termine && $encheresOk && ($remiseResume || $estVendeur))
                <button type="button" data-ouvrir-remise class="mb-2 flex min-h-11 max-w-[calc(100%-4rem)] items-center gap-1.5 rounded-full bg-black/45 px-3 py-2.5 text-left text-xs font-bold text-white backdrop-blur">
                    <span class="truncate" data-remise-pill>{{ $remiseResume ?: '⚙️ Régler la remise des articles' }}</span><span aria-hidden="true">›</span>
                </button>
            @endif

            <div data-epingle class="{{ $etatInitial['epingle'] ? '' : 'hidden' }} mb-2 mr-16 rounded-2xl bg-white p-2 text-gray-900 shadow-xl">
                <div class="flex items-center gap-2.5">
                    <img data-epingle-photo src="{{ $etatInitial['epingle']['photo'] ?? '' }}" alt="" class="h-14 w-14 shrink-0 rounded-xl bg-gray-100 object-cover">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-extrabold text-red-600">📌 En ce moment</p>
                        <p data-epingle-titre class="truncate text-sm font-bold">{{ $etatInitial['epingle']['titre'] ?? '' }}</p>
                        <p data-epingle-prix class="text-base font-extrabold">{{ $estVendeur ? ($etatInitial['epingle']['prix'] ?? '') : ($etatInitial['epingle']['prix_client'] ?? '') }}@unless($estVendeur)<span class="block text-[11px] font-bold leading-none text-teal-700">🛡️ sans frais en plus</span>@endunless</p>
                    </div>
                    @unless($estVendeur)
                        <form method="POST" data-acheter-form action="{{ $etatInitial['epingle'] ? route('live.acheter', [$live, $etatInitial['epingle']['id']]) : '#' }}">
                            @csrf
                            <button data-acheter class="h-12 min-w-[120px] rounded-xl bg-teal-600 px-3.5 text-sm font-extrabold text-white active:scale-95 disabled:bg-gray-300 disabled:text-gray-600">Acheter</button>
                        </form>
                    @endunless
                </div>
                <p data-epingle-info class="mt-1.5 hidden px-1 text-xs font-semibold text-amber-700"></p>
                <div data-pre class="mt-2 hidden items-center gap-2 border-t border-gray-100 px-1 pt-2">
                    <p class="min-w-0 flex-1 text-xs font-bold text-gray-700">🔨 <span data-pre-texte>L’enchère n’a pas encore commencé</span></p>
                    @if($estVendeur)
                        <button type="button" data-ouvrir-lancer class="shrink-0 rounded-xl bg-gray-900 px-3 py-2 text-xs font-extrabold text-white active:scale-95">Lancer l’enchère</button>
                    @else
                        <button type="button" data-pre-bouton class="shrink-0 rounded-xl border-2 border-teal-600 px-3 py-2 text-xs font-extrabold text-teal-800 active:scale-95">Pré-enchérir</button>
                    @endif
                </div>
            </div>

            {{-- ENCHÈRE (meilleure offre en direct ; le vendeur valide la vente) --}}
            {{-- CADEAU GRATUIT : participer d'un geste, tirage au sort à la fin --}}
            <div data-cadeau class="mb-2 mr-16 hidden overflow-hidden rounded-2xl bg-gradient-to-r from-fuchsia-600 to-pink-500 p-2.5 shadow-xl">
                <div class="flex items-center gap-2.5">
                    <span data-cadeau-visuel class="grid h-12 w-12 shrink-0 place-items-center overflow-hidden rounded-xl bg-white/20 text-2xl">🎁</span>
                    <div class="min-w-0 flex-1 leading-tight">
                        <p class="text-[11px] font-extrabold uppercase tracking-wide text-white/85">🎁 Cadeau gratuit</p>
                        <p data-cadeau-titre class="truncate text-sm font-extrabold"></p>
                        <p data-cadeau-sous class="text-xs text-white/90"></p>
                    </div>
                    <span data-cadeau-chrono class="shrink-0 text-lg font-black tabular-nums"></span>
                </div>
                <button type="button" data-cadeau-participer class="mt-2 w-full rounded-full bg-white py-2.5 text-sm font-black text-fuchsia-700 active:scale-[.98] disabled:opacity-80">Participer gratuitement 🎁</button>
                <a data-cadeau-contact href="#" class="mt-2 hidden w-full rounded-full bg-white py-2.5 text-center text-sm font-black text-fuchsia-700">✉️ Écrire au vendeur pour la remise</a>
                <p class="mt-1.5 text-center text-[10px] text-white/80">Gratuit et sans obligation d’achat · tirage au sort parmi les participants</p>
            </div>

            <div data-enchere class="mb-2 mr-16 hidden">
                <div class="mb-1.5 flex items-center gap-2">
                    <span data-ench-tete class="inline-flex max-w-full items-center gap-1.5 rounded-full bg-black/45 py-1 pl-1 pr-3 text-xs font-bold backdrop-blur">
                        <span data-ench-avatar class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-amber-500 text-[10px] font-extrabold">?</span>
                        <span data-ench-tete-texte class="truncate"></span>
                    </span>
                </div>
                <div class="flex items-center gap-2.5">
                    <img data-ench-photo src="" alt="" class="h-14 w-14 shrink-0 rounded-xl bg-white object-cover">
                    <div class="min-w-0 flex-1 leading-tight">
                        <p data-ench-titre class="truncate text-[15px] font-extrabold drop-shadow"></p>
                        <p data-ench-sous class="truncate text-xs text-white/80"></p>
                    </div>
                    <div class="shrink-0 text-right leading-tight">
                        <p data-ench-prix class="text-2xl font-black tabular-nums transition-transform"></p>
                        <p data-ench-chrono class="text-sm font-extrabold tabular-nums text-white/90"></p>
                    </div>
                </div>
                <div class="mt-2 flex gap-2">
                    <button type="button" data-ench-offre class="flex min-h-[48px] flex-1 items-center justify-center gap-2 rounded-full bg-teal-400 px-4 text-base font-black text-teal-950 shadow-lg shadow-teal-900/40 active:scale-[.97] disabled:bg-white/25 disabled:text-white disabled:shadow-none">
                        <span data-ench-offre-texte>Enchérir</span><span aria-hidden="true" class="tracking-[-3px]">››</span>
                    </button>
                    <button type="button" data-ench-perso class="min-h-[48px] shrink-0 rounded-full border-2 border-white/60 bg-black/25 px-4 text-sm font-extrabold active:scale-95">Mon offre</button>
                    <a data-ench-payer href="#" class="hidden min-h-[48px] flex-1 items-center justify-center rounded-full bg-teal-400 px-4 text-base font-black text-teal-950 shadow-lg">Payer</a>
                </div>
                @if($estVendeur)
                    <div data-ench-vendeur class="mt-2 hidden gap-2">
                        <button type="button" data-ench-accepter class="flex-1 rounded-full bg-teal-400 px-4 py-3 text-sm font-black text-teal-950 active:scale-95">✅ Accepter</button>
                        <button type="button" data-ench-refuser class="rounded-full border-2 border-white/60 px-4 py-3 text-sm font-extrabold active:scale-95">Garder l’article</button>
                    </div>
                @endif
            </div>

            @auth
                @if($live->statut !== 'termine')
                    <form data-chat-form class="mr-16 flex gap-2">
                        <label for="live-message" class="sr-only">Votre message</label>
                        <input id="live-message" maxlength="300" autocomplete="off" enterkeyhint="send" placeholder="{{ $estVendeur ? 'Écrire à vos spectateurs…' : 'Posez une question…' }}"
                               class="min-w-0 flex-1 rounded-full border-0 bg-white/20 px-4 py-2.5 text-base text-white placeholder-white/70 backdrop-blur focus:bg-white/30 focus:ring-2 focus:ring-white/60">
                        <button class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-teal-600 text-lg font-bold" aria-label="Envoyer">➤</button>
                    </form>
                @endif
            @elseif(! $termine)
                <a href="{{ route('login') }}" class="mr-16 block rounded-full bg-white/20 px-4 py-2.5 text-center text-sm font-semibold backdrop-blur">Connectez-vous pour discuter et acheter</a>
            @endauth
        </div>
    </div>

    {{-- Confirmation dans la page : la fenêtre native de l'iPhone met la
         caméra en pause (image figée jusqu'au changement de caméra). --}}
    <div data-dialogue class="fixed inset-0 z-[90] hidden items-end justify-center bg-black/50 p-4 sm:items-center" role="alertdialog" aria-modal="true">
        <div class="w-full max-w-sm rounded-2xl bg-white p-5 text-gray-900 shadow-2xl" style="margin-bottom:env(safe-area-inset-bottom)">
            <p data-dialogue-texte class="text-base font-bold"></p>
            <div class="mt-4 flex gap-2">
                <button type="button" data-dialogue-non class="flex-1 rounded-xl border border-gray-300 px-4 py-3 font-bold text-gray-800">Annuler</button>
                <button type="button" data-dialogue-oui class="flex-1 rounded-xl bg-red-600 px-4 py-3 font-bold text-white">Confirmer</button>
            </div>
        </div>
    </div>

    {{-- ENCHÈRES : règle à accepter une fois --}}
    {{-- REMISE : choix de l'acheteur (ou infos), réglages du vendeur --}}
    <div data-feuille-remise class="fixed inset-0 z-[86] hidden" role="dialog" aria-modal="true" aria-label="Remise des articles">
        <button type="button" data-fermer class="absolute inset-0 bg-black/50" aria-label="Fermer"></button>
        <div class="swp-feuille-monte absolute inset-x-0 bottom-0 mx-auto max-h-[88dvh] max-w-[480px] overflow-y-auto rounded-t-3xl bg-white p-5 text-gray-900" style="padding-bottom:max(20px, env(safe-area-inset-bottom))">
            <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-gray-300"></div>
            @if($estVendeur)
                <form method="POST" action="{{ route('live.remise.reglages', $live) }}" class="space-y-4">
                    @csrf
                    <p class="text-center text-lg font-extrabold">📦 Remise des articles gagnés</p>
                    @include('live.partials.remise-reglages', ['live' => $live])
                    <button class="w-full rounded-full bg-teal-600 py-3.5 text-base font-extrabold text-white active:scale-[.98]">Enregistrer</button>
                </form>
            @else
                <form data-remise-form class="space-y-3">
                    <p class="text-center text-lg font-extrabold">📦 Comment récupérer tes articles ?</p>
                    <p class="text-center text-sm text-gray-500">Choisis une fois pour tout le live. Tu paies tout en même temps que l’article.</p>
                    @if($remiseModes === [])
                        <p class="rounded-xl bg-gray-50 p-3 text-sm text-gray-700">Le vendeur n’a pas encore indiqué de mode de remise : ce sera une remise en main propre, à convenir avec lui.</p>
                    @endif
                    @isset($remiseModes['rdv'])
                        <label class="flex cursor-pointer gap-3 rounded-2xl border-2 border-gray-200 p-3 has-[:checked]:border-teal-600 has-[:checked]:bg-teal-50">
                            <input type="radio" name="mode" value="rdv" @checked($remiseChoix?->mode === 'rdv') class="mt-1 h-5 w-5 accent-teal-600">
                            <span><span class="block font-extrabold">🤝 Rendez-vous · gratuit</span>
                                <span class="block text-sm text-gray-600">{{ $remiseModes['rdv']['quand'] }} — {{ $remiseModes['rdv']['lieu'] }}</span></span>
                        </label>
                    @endisset
                    @isset($remiseModes['relais'])
                        <div class="rounded-2xl border-2 border-gray-200 p-3">
                            <label class="flex cursor-pointer gap-3">
                                <input type="radio" name="mode" value="relais" @checked($remiseChoix?->mode === 'relais') class="mt-1 h-5 w-5 accent-teal-600">
                                <span><span class="block font-extrabold">📦 Point relais · +{{ \App\Support\TableauDeBord::euros($remiseModes['relais']['frais']) }}</span>
                                    <span class="block text-sm text-gray-600">Choisis le plus proche de chez toi :</span></span>
                            </label>
                            <ul class="mt-2 max-h-56 space-y-1.5 overflow-y-auto">
                                @foreach($remisePoints as $p)
                                    <li><label class="flex cursor-pointer gap-2 rounded-xl bg-white p-2 text-sm has-[:checked]:ring-2 has-[:checked]:ring-teal-600">
                                        <input type="radio" name="relay_point_id" value="{{ $p->id }}" @checked((int) $remiseChoix?->relay_point_id === $p->id) class="mt-0.5 h-4 w-4 accent-teal-600">
                                        <span><b>{{ $p->name }}</b> · {{ $p->city }}<span class="block text-xs text-gray-500">{{ $p->address }}{{ $p->opening_hours ? ' · ' . $p->opening_hours : '' }}</span></span>
                                    </label></li>
                                @endforeach
                            </ul>
                        </div>
                    @endisset
                    @isset($remiseModes['livraison'])
                        <div class="rounded-2xl border-2 border-gray-200 p-3">
                            <label class="flex cursor-pointer gap-3">
                                <input type="radio" name="mode" value="livraison" @checked($remiseChoix?->mode === 'livraison') class="mt-1 h-5 w-5 accent-teal-600">
                                <span><span class="block font-extrabold">🚗 Livraison par le vendeur · {{ $remiseModes['livraison']['prix'] > 0 ? \App\Support\TableauDeBord::euros($remiseModes['livraison']['prix']) : 'offerte' }}</span>
                                    <span class="block text-sm text-gray-600">{{ $remiseModes['livraison']['zone'] ? 'Zone : ' . $remiseModes['livraison']['zone'] . '. ' : '' }}Payée une seule fois pour tout le live.</span></span>
                            </label>
                            <div class="mt-2 grid gap-2">
                                <input name="nom" value="{{ $remiseChoix->nom ?? auth()->user()?->name }}" placeholder="Nom complet" aria-label="Nom complet" autocomplete="name" class="rounded-xl border border-gray-200 px-3 py-2.5 text-sm">
                                <input name="telephone" value="{{ $remiseChoix->telephone ?? '' }}" placeholder="Téléphone" aria-label="Téléphone" type="tel" autocomplete="tel" class="rounded-xl border border-gray-200 px-3 py-2.5 text-sm">
                                <input name="adresse" value="{{ $remiseChoix->adresse ?? '' }}" placeholder="Adresse" aria-label="Adresse" autocomplete="street-address" class="rounded-xl border border-gray-200 px-3 py-2.5 text-sm">
                                <div class="grid grid-cols-[7rem_1fr] gap-2">
                                    <input name="code_postal" value="{{ $remiseChoix->code_postal ?? '' }}" placeholder="Code postal" aria-label="Code postal" inputmode="numeric" autocomplete="postal-code" class="rounded-xl border border-gray-200 px-3 py-2.5 text-sm">
                                    <input name="ville" value="{{ $remiseChoix->ville ?? '' }}" placeholder="Ville" aria-label="Ville" autocomplete="address-level2" class="rounded-xl border border-gray-200 px-3 py-2.5 text-sm">
                                </div>
                            </div>
                        </div>
                    @endisset
                    <p data-remise-erreur class="hidden rounded-xl bg-red-50 px-3 py-2 text-sm font-semibold text-red-700"></p>
                    @if($remiseModes !== [])
                        @auth
                            <button class="w-full rounded-full bg-teal-600 py-3.5 text-base font-extrabold text-white active:scale-[.98] disabled:opacity-60">Valider mon choix</button>
                        @else
                            <a href="{{ route('login') }}" class="block w-full rounded-full bg-teal-600 py-3.5 text-center text-base font-extrabold text-white">Me connecter pour enchérir</a>
                        @endauth
                    @endif
                </form>
            @endif
        </div>
    </div>

    @if($estVendeur)
        <div data-feuille-cadeau class="fixed inset-0 z-[85] hidden" role="dialog" aria-modal="true" aria-label="Offrir un cadeau">
            <button type="button" data-fermer class="absolute inset-0 bg-black/50" aria-label="Fermer"></button>
            <form data-cadeau-form class="swp-feuille-monte absolute inset-x-0 bottom-0 mx-auto max-w-[480px] rounded-t-3xl bg-white p-5 text-gray-900" style="padding-bottom:max(20px, env(safe-area-inset-bottom))">
                <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-gray-300"></div>
                <p class="text-center text-lg font-extrabold">🎁 Offrir un cadeau</p>
                <p class="mt-1 text-center text-sm text-gray-500">Les spectateurs participent d’un geste, un gagnant est tiré au hasard. Rien de mieux pour remplir ton live !</p>
                <label for="cadeau-titre" class="mt-4 mb-1 block text-xs font-extrabold uppercase tracking-wide text-gray-600">🎀 Ce que tu offres</label>
                <input id="cadeau-titre" name="titre" maxlength="120" required placeholder="ex. un bracelet, un t-shirt, un bon de 5 €…" class="w-full rounded-xl border border-gray-200 px-3 py-3 text-base">
                <label data-cadeau-epingle class="mt-2 hidden items-center gap-2 text-sm"><input type="checkbox" name="avec_article" value="1" class="h-5 w-5 accent-fuchsia-600"> <span>C’est l’article à l’écran : <b data-cadeau-epingle-titre></b></span></label>
                <p class="mt-4 mb-1 text-xs font-extrabold uppercase tracking-wide text-gray-600">⏱️ Durée de participation</p>
                <div class="grid grid-cols-3 gap-2">
                    @foreach(\App\Support\LiveCadeaux::DUREES as $d)
                        <label class="cursor-pointer"><input type="radio" name="duree" value="{{ $d }}" @checked($d === 60) class="peer sr-only">
                            <span class="block rounded-xl border-2 border-gray-200 py-2.5 text-center font-bold peer-checked:border-fuchsia-600 peer-checked:bg-fuchsia-50">{{ $d < 60 ? $d . ' s' : ($d / 60) . ' min' }}</span></label>
                    @endforeach
                </div>
                <p data-cadeau-erreur class="mt-3 hidden rounded-xl bg-red-50 px-3 py-2 text-sm font-semibold text-red-700"></p>
                <button class="mt-4 w-full rounded-full bg-fuchsia-600 py-3.5 text-base font-extrabold text-white active:scale-[.98]">🎁 Lancer le tirage</button>
                <p class="mt-2 text-center text-xs text-gray-500">Gratuit et sans obligation d’achat pour les participants : c’est la loi.</p>
            </form>
        </div>
    @endif

    {{-- ACHAT EN UN GESTE : confirmation avec le détail du prix --}}
    <div data-feuille-achat class="fixed inset-0 z-[86] hidden" role="dialog" aria-modal="true" aria-label="Acheter en un geste">
        <button type="button" data-fermer class="absolute inset-0 bg-black/50" aria-label="Fermer"></button>
        <div class="swp-feuille-monte absolute inset-x-0 bottom-0 mx-auto max-w-[480px] rounded-t-3xl bg-white p-5 text-gray-900" style="padding-bottom:max(20px, env(safe-area-inset-bottom))">
            <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-gray-300"></div>
            <p class="text-center text-lg font-extrabold">🛍️ Acheter en un geste</p>
            <p data-achat-titre class="mt-1 truncate text-center text-sm font-semibold text-gray-500"></p>
            <dl data-achat-lignes class="mt-4 space-y-1.5 text-sm"></dl>
            <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-3 text-lg font-black"><span>Total</span><span data-achat-total></span></div>
            <p class="mt-3 rounded-xl bg-gray-50 px-3 py-2 text-sm text-gray-700">🧺 Ajouté à ton <b>panier du live</b> : tout est payé <b>en une seule fois</b> avec <b data-achat-carte></b> à la fin du live.<br><span data-achat-remise></span></p>
            <p data-achat-panier class="mt-2 hidden text-center text-xs font-semibold text-gray-500"></p>
            <p data-achat-erreur class="mt-3 hidden rounded-xl bg-red-50 px-3 py-2 text-sm font-semibold text-red-700"></p>
            <button type="button" data-achat-payer class="mt-4 w-full rounded-full bg-teal-600 py-3.5 text-base font-extrabold text-white active:scale-[.98] disabled:opacity-60"></button>
            <button type="button" data-fermer class="mt-2 w-full rounded-full bg-gray-100 py-3 text-sm font-bold">Annuler</button>
        </div>
    </div>

    <div data-feuille-regle class="fixed inset-0 z-[85] hidden" role="dialog" aria-modal="true" aria-label="Règle des enchères">
        <button type="button" data-fermer class="absolute inset-0 bg-black/50" aria-label="Fermer"></button>
        <div class="swp-feuille-monte absolute inset-x-0 bottom-0 mx-auto max-w-[480px] rounded-t-3xl bg-white p-5 text-gray-900" style="padding-bottom:max(20px, env(safe-area-inset-bottom))">
            <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-gray-300"></div>
            <p class="text-center text-lg font-extrabold">🔨 Avant ta première offre</p>
            <ul class="mt-3 space-y-2 text-sm text-gray-700">
                <li>✅ Ton offre <b>t’engage</b> : si tu as la meilleure offre et que le vendeur accepte, l’article va dans ton <b>panier du live</b>, au prix de ton offre : <b>aucun frais en plus</b>, la protection acheteur est comprise.</li>
                <li>💳 Ta carte est débitée <b>une seule fois, à la fin du live</b>, pour tout ton panier. Si tu ne gagnes rien, tu ne paies rien.</li>
                <li>📦 Tu récupères tes articles comme proposé par le vendeur : rendez-vous, point relais ou livraison.</li>
                <li>⚠️ Deux enchères gagnées sans payer = plus d’enchères possibles.</li>
            </ul>
            <div data-carte-zone class="mt-4 hidden">
                <p class="mb-2 text-sm font-extrabold">Ta carte bancaire <span class="font-semibold text-gray-500">· enregistrée de façon sécurisée par Stripe</span></p>
                <div data-carte-element class="min-h-[120px]"><p class="py-8 text-center text-sm text-gray-500">Chargement du formulaire sécurisé…</p></div>
                <p class="mt-2 text-[11px] text-gray-500">En enregistrant ta carte, tu autorises Swap’Îles, via Stripe, à la débiter des enchères que tu remportes et des achats en un geste que tu confirmes, selon les <a href="{{ route('legal.cgv') }}#carte" target="_blank" class="font-semibold text-teal-700 underline">CGV (articles 9 et 10)</a>.</p>
                <p data-carte-erreur class="mt-2 hidden rounded-xl bg-red-50 px-3 py-2 text-sm font-semibold text-red-700"></p>
            </div>
            <button type="button" data-regle-ok class="mt-5 w-full rounded-full bg-teal-600 py-3.5 text-base font-extrabold text-white active:scale-[.98] disabled:opacity-60">J’ai compris, j’enchéris</button>
        </div>
    </div>

    {{-- ENCHÈRES : mon offre / pré-enchère --}}
    <div data-feuille-offre class="fixed inset-0 z-[85] hidden" role="dialog" aria-modal="true" aria-label="Mon offre">
        <button type="button" data-fermer class="absolute inset-0 bg-black/50" aria-label="Fermer"></button>
        <form data-offre-form class="swp-feuille-monte absolute inset-x-0 bottom-0 mx-auto max-w-[480px] rounded-t-3xl bg-white p-5 text-gray-900" style="padding-bottom:max(20px, env(safe-area-inset-bottom))">
            <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-gray-300"></div>
            <p data-offre-titre class="text-center text-lg font-extrabold">Mon offre</p>
            <p data-offre-aide class="mt-1 text-center text-sm text-gray-500"></p>
            <label for="live-offre" class="sr-only">Montant en euros</label>
            <div class="mt-4 flex items-center justify-center gap-2">
                <input id="live-offre" data-offre-montant type="number" inputmode="decimal" step="0.5" min="1" class="w-40 rounded-2xl border-2 border-gray-200 px-4 py-3 text-center text-3xl font-black focus:border-teal-500 focus:ring-0">
                <span class="text-3xl font-black">€</span>
            </div>
            <div class="mt-3 flex justify-center gap-2">
                @foreach([1, 2, 5, 10] as $plus)
                    <button type="button" data-offre-plus="{{ $plus }}" class="rounded-full bg-gray-100 px-3.5 py-2 text-sm font-extrabold active:scale-95">+{{ $plus }} €</button>
                @endforeach
            </div>
            <p data-offre-erreur class="mt-3 hidden text-center text-sm font-bold text-red-600"></p>
            <button class="mt-4 w-full rounded-full bg-teal-600 py-3.5 text-base font-extrabold text-white active:scale-[.98]">Valider mon offre</button>
        </form>
    </div>

    @if($estVendeur)
        {{-- ENCHÈRES : le vendeur lance le compte à rebours --}}
        <div data-feuille-lancer class="fixed inset-0 z-[85] hidden" role="dialog" aria-modal="true" aria-label="Lancer l’enchère">
            <button type="button" data-fermer class="absolute inset-0 bg-black/50" aria-label="Fermer"></button>
            <form data-lancer-form class="swp-feuille-monte absolute inset-x-0 bottom-0 mx-auto max-w-[480px] rounded-t-3xl bg-white p-5 text-gray-900" style="padding-bottom:max(20px, env(safe-area-inset-bottom))">
                <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-gray-300"></div>
                <p class="text-center text-lg font-extrabold">🔨 Lancer l’enchère</p>
                <p data-lancer-article class="mt-1 truncate text-center text-sm font-semibold text-gray-500"></p>
                <input type="hidden" name="listing_id">
                <label class="mt-4 block text-sm font-bold" for="lancer-depart">Prix de départ</label>
                <div class="mt-1 flex items-center gap-2"><input id="lancer-depart" name="depart" type="number" inputmode="decimal" min="1" step="0.5" required class="w-32 rounded-xl border-2 border-gray-200 px-3 py-2.5 text-xl font-black focus:border-teal-500 focus:ring-0"><span class="text-xl font-black">€</span></div>
                <p class="mt-1 text-xs text-gray-500">Prix de l’annonce : <b data-lancer-prix-annonce></b>. C’est le prix minimum : la 1re offre se fait à ce prix, puis chaque offre ajoute le montant ci-dessous.</p>
                <p class="mt-4 text-sm font-bold">Chaque offre ajoute</p>
                <div class="mt-1 flex gap-2" data-choix="pas">
                    @foreach(\App\Support\LiveEncheres::PAS as $i => $pas)
                        <label class="flex-1"><input type="radio" name="pas" value="{{ $pas }}" class="peer sr-only" @checked($i === 1)><span class="block rounded-xl border-2 border-gray-200 py-2 text-center text-sm font-extrabold peer-checked:border-teal-600 peer-checked:bg-teal-50">+{{ $pas / 100 }} €</span></label>
                    @endforeach
                </div>
                <p class="mt-4 text-sm font-bold">Durée</p>
                <div class="mt-1 flex gap-2">
                    @foreach(\App\Support\LiveEncheres::DUREES as $i => $duree)
                        <label class="flex-1"><input type="radio" name="duree" value="{{ $duree }}" class="peer sr-only" @checked($i === 0)><span class="block rounded-xl border-2 border-gray-200 py-2 text-center text-sm font-extrabold peer-checked:border-teal-600 peer-checked:bg-teal-50">{{ $duree < 60 ? $duree . ' s' : ($duree / 60) . ' min' }}</span></label>
                    @endforeach
                </div>
                <label class="mt-4 flex items-start gap-3 rounded-xl bg-gray-50 p-3 text-sm">
                    <input type="checkbox" name="mort_subite" value="1" class="mt-0.5 h-5 w-5 rounded text-teal-600">
                    <span><b>Mort subite</b> : pas de prolongation. Sinon, une offre dans les {{ \App\Support\LiveEncheres::PROLONGATION }} dernières secondes rajoute {{ \App\Support\LiveEncheres::PROLONGATION }} s.</span>
                </label>
                <p data-lancer-erreur class="mt-3 hidden text-center text-sm font-bold text-red-600"></p>
                <button class="mt-4 w-full rounded-full bg-red-600 py-3.5 text-base font-extrabold text-white active:scale-[.98]">🔨 Lancer maintenant</button>
                <p class="mt-2 text-center text-xs text-gray-500">À la fin, c’est vous qui acceptez la meilleure offre.</p>
            </form>
        </div>
    @endif

    {{-- ENCHÈRES : gagné ! --}}
    <div data-gagne class="fixed inset-0 z-[88] hidden items-center justify-center bg-black/55 p-6" role="alertdialog" aria-modal="true">
        <div class="w-full max-w-xs rounded-3xl bg-white p-6 text-center text-gray-900 shadow-2xl">
            <p class="text-5xl" aria-hidden="true">🏆</p>
            <p class="mt-2 text-2xl font-black">Tu as remporté !</p>
            <p data-gagne-texte class="mt-1 text-sm text-gray-600"></p>
            <a data-gagne-payer href="#" class="mt-4 block rounded-full bg-teal-600 py-3.5 text-base font-extrabold text-white">Payer maintenant</a>
            <button type="button" data-fermer class="mt-2 w-full rounded-full bg-gray-100 py-3 text-sm font-bold">Plus tard (dans le live)</button>
        </div>
    </div>

    @if($estVendeur)
        {{-- Modération d'un message du chat : un seul bouton ⋯ par message, deux choix bien séparés. --}}
        <div data-feuille-moderation class="fixed inset-0 z-[86] hidden" role="dialog" aria-modal="true" aria-label="Modérer le message">
            <button type="button" data-fermer class="absolute inset-0 bg-black/50" aria-label="Fermer"></button>
            <div class="swp-feuille-monte absolute inset-x-0 bottom-0 mx-auto max-w-[480px] rounded-t-3xl bg-white p-4 text-gray-900" style="padding-bottom:max(16px, env(safe-area-inset-bottom))">
                <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-gray-300"></div>
                <p class="truncate px-1 text-sm text-gray-500">Message de <b data-moderation-auteur class="text-gray-900"></b></p>
                <p data-moderation-texte class="mb-3 line-clamp-2 px-1 text-sm font-semibold"></p>
                <button type="button" data-moderation-masquer class="flex min-h-12 w-full items-center gap-3 rounded-2xl px-3 text-left text-base font-bold hover:bg-gray-50">🙈 Masquer ce message</button>
                <button type="button" data-moderation-exclure class="mt-1 flex min-h-12 w-full items-center gap-3 rounded-2xl px-3 text-left text-base font-bold text-red-600 hover:bg-red-50">🚫 Exclure ce membre du live</button>
                <button type="button" data-fermer class="mt-2 min-h-12 w-full rounded-full bg-gray-100 text-sm font-bold">Annuler</button>
            </div>
        </div>
    @endif

    {{-- Articles du live (panneau du bas) --}}
    <div data-feuille class="fixed inset-0 z-[70] hidden" role="dialog" aria-modal="true" aria-label="Articles du live">
        <button type="button" data-fermer-articles class="absolute inset-0 bg-black/50" aria-label="Fermer"></button>
        <div class="absolute inset-x-0 bottom-0 mx-auto max-h-[70vh] max-w-[480px] overflow-y-auto rounded-t-3xl bg-white p-4 text-gray-900" style="padding-bottom:max(16px, env(safe-area-inset-bottom))">
            <div class="mx-auto mb-3 h-1.5 w-10 rounded-full bg-gray-300"></div>
            <div class="mb-3 flex items-center justify-between">
                <p class="text-base font-extrabold">🛍️ Articles du live</p>
                <button type="button" data-fermer-articles class="grid h-11 w-11 place-items-center rounded-full bg-gray-100 font-bold" aria-label="Fermer">✕</button>
            </div>
            @if($estVendeur)
                <p class="mb-2 rounded-xl bg-teal-50 px-3 py-2 text-xs font-semibold text-teal-900">Vos articles sont <b>masqués</b> au départ. Dévoilez-les au fil du live 👁, ou mettez-en un <b>en avant</b> 📌 pour l’afficher en grand à l’écran.</p>
                <ul class="divide-y divide-gray-100">
                    @foreach($live->articles as $a)
                        @php $vendu = $a->status === 'sold'; $visible = (bool) $a->pivot->visible; @endphp
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5">
                            <img src="{{ \App\Support\Vignette::url($a->images->sortBy('order')->first()?->url) }}" alt="{{ $a->title }}" class="h-14 w-14 shrink-0 rounded-xl bg-gray-100 object-cover">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-bold">{{ $vendu ? '✅ ' : '' }}{{ $a->title }}</p>
                                <p class="text-sm font-extrabold">{{ \App\Support\TableauDeBord::euros((float) $a->price) }}</p>
                            </div>
                            <button type="button" data-visibilite="{{ route('live.visibilite', [$live, $a], false) }}" data-visible="{{ $visible ? '1' : '0' }}" data-listing="{{ $a->id }}"
                                    class="min-h-11 shrink-0 rounded-xl border px-3 text-xs font-extrabold data-[visible=0]:border-gray-300 data-[visible=0]:text-gray-500 data-[visible=1]:border-teal-600 data-[visible=1]:bg-teal-50 data-[visible=1]:text-teal-800">
                                <span class="in-data-[visible=1]:hidden">🙈 Masqué</span><span class="hidden in-data-[visible=1]:inline">👁 Visible</span>
                            </button>
                            @unless($vendu || $termine)
                                <button type="button" data-epingler="{{ route('live.epingler', $live, false) }}" data-listing="{{ $a->id }}"
                                        @if($live->article_epingle_id === $a->id) data-actif="1" @endif
                                        class="grid h-11 w-11 shrink-0 place-items-center rounded-xl border-2 border-teal-600 text-base data-[actif=1]:bg-teal-600" aria-label="Mettre en avant à l’écran">📌</button>
                            @endunless
                            @if($encheresOk && ! $vendu && ! $termine)
                                    {{-- Mode de vente de l'article : un interrupteur clair, et « Lancer » à côté. --}}
                                    <div class="flex basis-full items-center gap-2 pl-[4.25rem]">
                                        <button type="button" data-mode="{{ route('live.enchere.mode', [$live, $a], false) }}" data-valeur="{{ $a->pivot->mode ?? 'fixe' }}" data-listing="{{ $a->id }}" data-titre="{{ $a->title }}" data-prix="{{ (float) $a->price }}"
                                                class="group grid min-h-11 grid-cols-2 rounded-full bg-gray-100 p-0.5 text-xs font-extrabold" aria-label="Prix fixe ou enchère (toucher pour changer)">
                                            <span class="flex min-h-10 items-center rounded-full px-3.5 text-gray-500 group-data-[valeur=fixe]:bg-white group-data-[valeur=fixe]:text-gray-900 group-data-[valeur=fixe]:shadow">💶 Fixe</span>
                                            <span class="flex min-h-10 items-center rounded-full px-3.5 text-gray-500 group-data-[valeur=enchere]:bg-amber-500 group-data-[valeur=enchere]:text-white group-data-[valeur=enchere]:shadow">🔨 Enchère</span>
                                        </button>
                                        <button type="button" data-lancer-ligne="{{ $a->id }}" class="{{ ($a->pivot->mode ?? 'fixe') === 'enchere' ? '' : 'hidden' }} min-h-11 rounded-full bg-red-600 px-4 text-xs font-extrabold text-white active:scale-95">Lancer ▶</button>
                                    </div>
                                @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <ul data-liste-articles class="divide-y divide-gray-100"></ul>
                <p data-articles-vide class="hidden py-8 text-center text-sm font-semibold text-gray-500">{{ $termine ? 'Aucun article présenté.' : 'Le vendeur va bientôt dévoiler ses articles 👀' }}</p>
                <script type="application/json" data-articles-initiaux>@json($etatInitial['articles'])</script>
            @endif
        </div>
    </div>
</section>

<script>
(function () {
    var racine = document.querySelector('[data-live]');
    if (!racine) return;
    var jetonCsrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var vendeur = racine.dataset.vendeur === '1';
    var chat = racine.querySelector('[data-chat]');
    var zoneCoeurs = racine.querySelector('[data-coeurs-zone]');
    var dernier = 0;
    var coeursConnus = parseInt(racine.dataset.coeursInitial || '0', 10);
    var actif = true;
    var modeReplay = racine.dataset.replay === '1';
    if (modeReplay) vendeur = false; // pas d'outils de modération sur un replay

    // Page de live : rien ne défile derrière.
    document.documentElement.style.overflow = 'hidden';
    var minuteries = [];
    function quitter() {
        actif = false;
        minuteries.forEach(clearInterval);
        document.documentElement.style.overflow = '';
        // Spectateur : la connexion continue dans le mini-lecteur
        // (resources/js/mini-live.js), qui décide de la garder ou non.
        var S = window.swpLiveEnCours;
        if (S && !S.ferme && !window.swpMiniLive) S.fermer();
        if (window.swpLiveSalle && !(S && S.salle === window.swpLiveSalle)) { try { window.swpLiveSalle.disconnect(); } catch (e) {} window.swpLiveSalle = null; }
    }
    // « ✕ Quitter le live » : on quitte vraiment, pas de mini-lecteur.
    racine.querySelectorAll('[data-quitter-live]').forEach(function (a) {
        a.addEventListener('click', function () { if (window.swpLiveEnCours) window.swpLiveEnCours.quitte = true; });
    });
    document.addEventListener('turbo:before-render', quitter, { once: true });
    window.addEventListener('pagehide', quitter, { once: true });

    // Confirmation dans la page (jamais window.confirm : elle fige la caméra sur iPhone).
    var dialogue = racine.querySelector('[data-dialogue]');
    function demander(texte, libelleOui) {
        return new Promise(function (resoudre) {
            dialogue.querySelector('[data-dialogue-texte]').textContent = texte;
            dialogue.querySelector('[data-dialogue-oui]').textContent = libelleOui || 'Confirmer';
            dialogue.classList.remove('hidden'); dialogue.classList.add('flex');
            function fin(ok) {
                dialogue.classList.add('hidden'); dialogue.classList.remove('flex');
                dialogue.querySelector('[data-dialogue-oui]').onclick = null;
                dialogue.querySelector('[data-dialogue-non]').onclick = null;
                if (window.swpReprendreVideo) window.swpReprendreVideo();
                resoudre(ok);
            }
            dialogue.querySelector('[data-dialogue-oui]').onclick = function () { fin(true); };
            dialogue.querySelector('[data-dialogue-non]').onclick = function () { fin(false); };
        });
    }
    racine.querySelectorAll('form[data-confirmer]').forEach(function (f) {
        f.addEventListener('submit', function (ev) {
            if (f.dataset.confirme === '1') return;
            ev.preventDefault();
            demander(f.dataset.confirmer, f.dataset.confirmerOui).then(function (ok) {
                if (ok) { f.dataset.confirme = '1'; f.submit(); }
            });
        });
    });

    function poster(url, donnees) {
        return fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': jetonCsrf },
            body: JSON.stringify(donnees || {}),
        });
    }

    // --- Cœurs ---------------------------------------------------------------
    var formes = ['❤️', '❤️', '❤️', '💖', '💕', '🧡', '💛'];
    function envolerCoeur(delai) {
        setTimeout(function () {
            if (!actif) return;
            var c = document.createElement('span');
            c.className = 'swp-coeur';
            c.textContent = formes[Math.floor(Math.random() * formes.length)];
            c.style.setProperty('--dx', (Math.random() * 70 - 50).toFixed(0) + 'px');
            c.style.setProperty('--rot', (Math.random() * 40 - 20).toFixed(0) + 'deg');
            c.style.setProperty('--duree', (1.8 + Math.random() * 1.2).toFixed(2) + 's');
            c.style.fontSize = (24 + Math.random() * 14).toFixed(0) + 'px';
            c.addEventListener('animationend', function () { c.remove(); });
            zoneCoeurs.appendChild(c);
        }, delai || 0);
    }

    var boutonCoeur = racine.querySelector('[data-coeur]');
    if (boutonCoeur) boutonCoeur.addEventListener('click', function () {
        coeursConnus++;
        envolerCoeur(0);
        if (navigator.vibrate) navigator.vibrate(10);
        poster(racine.dataset.coeurUrl);
    });

    // --- Partager ------------------------------------------------------------
    // Le menu de partage du téléphone s'ouvre PAR-DESSUS le live : on choisit
    // WhatsApp, Messenger… on envoie, et on revient direct au live, qui n'a
    // pas été interrompu. Sans menu natif, on copie le lien.
    function bulle(texte) {
        var b = document.createElement('div');
        b.className = 'fixed left-1/2 top-1/3 z-[80] w-max max-w-[85vw] -translate-x-1/2 rounded-2xl bg-white px-5 py-3 text-center text-sm font-extrabold text-gray-900 shadow-2xl';
        b.textContent = texte;
        document.body.appendChild(b);
        setTimeout(function () { b.remove(); }, texte && texte.length > 60 ? 4000 : 2200);
    }
    function partager() {
        var url = racine.dataset.partageUrl, texte = racine.dataset.partageTexte;
        var cap = window.Capacitor;
        var natif = cap && cap.isNativePlatform && cap.isNativePlatform() && cap.Plugins && cap.Plugins.Share;
        if (natif) { cap.Plugins.Share.share({ title: "Live Swap'Îles", text: texte, url: url }).catch(function () {}); return; }
        if (navigator.share) { navigator.share({ title: "Live Swap'Îles", text: texte, url: url }).catch(function () {}); return; }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(function () { bulle('✅ Lien copié, collez-le à vos amis'); }, function () { window.prompt('Copiez le lien :', url); });
        } else { window.prompt('Copiez le lien :', url); }
    }
    racine.querySelectorAll('[data-partager]').forEach(function (b) { b.addEventListener('click', partager); });

    // --- Chat ----------------------------------------------------------------
    var couleurs = ['#f59e0b', '#8b5cf6', '#ec4899', '#3b82f6', '#22c55e', '#ef4444', '#14b8a6'];
    function couleurDe(nom) { var h = 0; for (var i = 0; i < nom.length; i++) h = (h * 31 + nom.charCodeAt(i)) % 997; return couleurs[h % couleurs.length]; }
    function ajouterMessage(m) {
        var ligne = document.createElement('div');
        ligne.dataset.message = m.id;
        if (m.type !== 'message' && m.type !== 'offre') {
            ligne.className = 'w-max max-w-full rounded-xl bg-black/35 px-2.5 py-1 text-xs font-bold text-amber-200';
            ligne.textContent = m.texte;
        } else {
            // Photo de profil (initiale colorée), pseudo, puis message ; les offres en vert.
            ligne.className = 'flex items-start gap-2 leading-snug drop-shadow-[0_1px_2px_rgba(0,0,0,.8)]';
            var auteur = m.auteur || 'Membre';
            var pp = document.createElement('span');
            pp.className = 'grid h-7 w-7 shrink-0 place-items-center rounded-full text-xs font-extrabold text-white';
            pp.style.background = couleurDe(auteur);
            pp.textContent = auteur.charAt(0).toUpperCase();
            var corps = document.createElement('span');
            corps.className = 'min-w-0';
            var nom = document.createElement('span');
            nom.className = 'block text-xs font-semibold ' + (m.vendeur ? 'text-teal-300' : 'text-white/70');
            nom.textContent = auteur + (m.vendeur ? ' ⭐' : '');
            var texte = document.createElement('span');
            texte.className = m.type === 'offre' ? 'font-extrabold text-teal-300' : 'font-semibold text-white';
            texte.textContent = m.texte;
            corps.appendChild(nom); corps.appendChild(texte);
            ligne.appendChild(pp); ligne.appendChild(corps);
            if (vendeur && !m.vendeur) {
                // Un seul bouton ⋯ (cible ≥ 44 px) qui ouvre « masquer / exclure ».
                corps.classList.add('flex-1');
                var outils = document.createElement('button');
                outils.type = 'button';
                outils.className = '-my-2 -mr-2 grid h-11 w-11 shrink-0 place-items-center rounded-full text-lg font-bold text-white/80 active:bg-white/15';
                outils.setAttribute('aria-label', 'Modérer le message de ' + auteur);
                outils.setAttribute('data-moderer', '');
                outils.textContent = '⋯';
                outils.onclick = function () { ouvrirModeration(m, ligne, auteur); };
                ligne.appendChild(outils);
            }
        }
        var enBas = chat.scrollTop + chat.clientHeight >= chat.scrollHeight - 40;
        chat.appendChild(ligne);
        while (chat.children.length > 80) chat.firstChild.remove();
        if (enBas) chat.scrollTop = chat.scrollHeight;
    }

    var feuilleModeration = racine.querySelector('[data-feuille-moderation]');
    function fermerModeration() { if (feuilleModeration) feuilleModeration.classList.add('hidden'); }
    if (feuilleModeration) feuilleModeration.querySelectorAll('[data-fermer]').forEach(function (b) { b.addEventListener('click', fermerModeration); });
    function ouvrirModeration(m, ligne, auteur) {
        if (!feuilleModeration) return;
        feuilleModeration.querySelector('[data-moderation-auteur]').textContent = auteur;
        feuilleModeration.querySelector('[data-moderation-texte]').textContent = m.texte || '';
        feuilleModeration.querySelector('[data-moderation-masquer]').onclick = function () {
            fermerModeration();
            poster(location.pathname + '/messages/' + m.id + '/masquer').then(function () { ligne.remove(); });
        };
        feuilleModeration.querySelector('[data-moderation-exclure]').onclick = function () {
            fermerModeration();
            demander('Exclure ce membre du live ?', 'Exclure').then(function (ok) {
                if (ok) poster(location.pathname + '/messages/' + m.id + '/exclure').then(function () { ligne.remove(); });
            });
        };
        feuilleModeration.classList.remove('hidden');
    }

    var form = racine.querySelector('[data-chat-form]');
    if (form) form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var champ = form.querySelector('input');
        var texte = champ.value.trim();
        if (!texte) return;
        champ.value = '';
        poster(racine.dataset.messageUrl, { texte: texte }).then(function () { chat.scrollTop = chat.scrollHeight; });
    });

    // --- Article mis en avant ------------------------------------------------
    function majEpingle(e) {
        var bloc = racine.querySelector('[data-epingle]');
        if (!e) { bloc.classList.add('hidden'); return; }
        bloc.classList.remove('hidden');
        var photo = racine.querySelector('[data-epingle-photo]');
        if (photo.getAttribute('src') !== (e.photo || '')) photo.src = e.photo || '';
        racine.querySelector('[data-epingle-titre]').textContent = e.titre;
        var pe = racine.querySelector('[data-epingle-prix]');
        if (racine.dataset.vendeur === '1' || !e.prix_client) pe.textContent = e.prix;
        else pe.innerHTML = echapper(e.prix_client) + '<span class="block text-[11px] font-bold leading-none text-teal-700">🛡️ sans frais en plus</span>';
        var info = racine.querySelector('[data-epingle-info]');
        var bouton = racine.querySelector('[data-acheter]');
        var formAchat = racine.querySelector('[data-acheter-form]');
        var texte = e.vendu ? '✅ Vendu !' : (e.reserve ? '⏳ Quelqu’un est en train de l’acheter…' : (!e.achetable && e.mode !== 'enchere' ? 'Paiement en ligne non disponible pour cet article.' : ''));
        info.textContent = texte;
        info.classList.toggle('hidden', !texte);
        if (bouton && formAchat) {
            formAchat.action = location.pathname + '/acheter/' + e.id;
            bouton.disabled = e.vendu || e.reserve || !e.achetable || e.dans_mon_panier;
            bouton.textContent = e.vendu ? 'Vendu' : (e.dans_mon_panier ? '🧺 Pris' : 'Acheter');
        }
        racine.querySelectorAll('[data-epingler]').forEach(function (b) { b.dataset.actif = String(b.dataset.listing) === String(e.id) ? '1' : '0'; });
    }

    // --- Articles (panneau) --------------------------------------------------
    var feuille = racine.querySelector('[data-feuille]');
    racine.querySelector('[data-ouvrir-articles]').addEventListener('click', function () { feuille.classList.remove('hidden'); });
    racine.querySelectorAll('[data-fermer-articles]').forEach(function (b) { b.addEventListener('click', function () { feuille.classList.add('hidden'); }); });
    racine.querySelectorAll('[data-epingler]').forEach(function (b) {
        b.addEventListener('click', function () {
            racine.querySelectorAll('[data-epingler]').forEach(function (x) { x.dataset.actif = x === b ? '1' : '0'; });
            // Mis en avant = forcément visible.
            var v = racine.querySelector('[data-visibilite][data-listing="' + b.dataset.listing + '"]');
            if (v) v.dataset.visible = '1';
            poster(b.dataset.epingler, { listing_id: b.dataset.listing });
            setTimeout(function () { feuille.classList.add('hidden'); }, 250);
        });
    });
    // Vendeur : montrer / cacher un article dans la liste des spectateurs.
    racine.querySelectorAll('[data-visibilite]').forEach(function (b) {
        b.addEventListener('click', function () {
            var visible = b.dataset.visible !== '1';
            b.dataset.visible = visible ? '1' : '0';
            if (!visible) {
                var e = racine.querySelector('[data-epingler][data-listing="' + b.dataset.listing + '"]');
                if (e) e.dataset.actif = '0';
            }
            poster(b.dataset.visibilite, { visible: visible });
        });
    });

    // Spectateur : la liste se remplit au fur et à mesure que le vendeur dévoile.
    var liste = racine.querySelector('[data-liste-articles]');
    var nbArticles = racine.querySelector('[data-nb-articles]');
    var boutonArticles = racine.querySelector('[data-ouvrir-articles]');
    var signatureArticles = null, nbConnus = null;
    function echapper(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
    function majArticles(articles) {
        if (!liste || !articles) return;
        var signature = JSON.stringify(articles);
        if (signature === signatureArticles) return;
        signatureArticles = signature;
        var enDirect = racine.dataset.statut === 'en_direct';
        liste.innerHTML = articles.map(function (a) {
            var action;
            if (a.vendu) action = '<span class="shrink-0 rounded-lg bg-gray-100 px-3 py-2 text-xs font-bold text-gray-500">✅ Vendu</span>';
            else if (enDirect && a.achetable) action = '<form method="POST" action="' + racine.dataset.acheterBase + '/' + a.id + '" class="shrink-0"><input type="hidden" name="_token" value="' + jetonCsrf + '"><button class="rounded-xl bg-teal-600 px-4 py-2.5 text-sm font-extrabold text-white active:scale-95">Acheter</button></form>';
            else action = '<a href="' + echapper(a.lien) + '" class="shrink-0 rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold text-gray-700">Voir</a>';
            return '<li class="flex items-center gap-3 py-2.5"><img src="' + echapper(a.photo || '') + '" alt="" class="h-16 w-16 shrink-0 rounded-xl bg-gray-100 object-cover">'
                + '<div class="min-w-0 flex-1"><p class="truncate text-sm font-bold">' + echapper(a.titre) + '</p><p class="text-sm font-extrabold">' + (racine.dataset.vendeur === '1' || !a.prix_client ? echapper(a.prix) : echapper(a.prix_client) + ' <span class="text-[11px] font-bold text-teal-700">🛡️ sans frais</span>') + '</p></div>' + action + '</li>';
        }).join('');
        racine.querySelector('[data-articles-vide]').classList.toggle('hidden', articles.length > 0);
        nbArticles.textContent = articles.length;
        nbArticles.classList.toggle('hidden', articles.length === 0);
        // Nouvel article dévoilé : le bouton 🛍️ s'anime.
        if (nbConnus !== null && articles.length > nbConnus) {
            boutonArticles.classList.add('ring-4', 'ring-teal-400', 'scale-110');
            setTimeout(function () { boutonArticles.classList.remove('ring-4', 'ring-teal-400', 'scale-110'); }, 2500);
        }
        nbConnus = articles.length;
    }
    var initiaux = racine.querySelector('[data-articles-initiaux]');
    if (initiaux) { try { majArticles(JSON.parse(initiaux.textContent)); } catch (e) {} }

    // --- ENCHÈRES ------------------------------------------------------------
    var blocEnch = racine.querySelector('[data-enchere]');
    var blocEpingle = racine.querySelector('[data-epingle]');
    var ench = null, fin = 0, pre = null, refus = null, refusEnchere = null, attenteRegle = null, dejaFete = {};
    var $e = function (sel) { return racine.querySelector(sel); };
    var feuilleRegle = $e('[data-feuille-regle]'), feuilleOffre = $e('[data-feuille-offre]'), feuilleLancer = $e('[data-feuille-lancer]'), gagne = $e('[data-gagne]');
    var feuilleRemise = $e('[data-feuille-remise]');
    function ouvrir(f) { if (f) { f.classList.remove('hidden'); if (f === gagne) f.classList.add('flex'); } }
    function fermer(f) { if (f) { f.classList.add('hidden'); f.classList.remove('flex'); } }
    [feuilleRegle, feuilleOffre, feuilleLancer, gagne, feuilleRemise].forEach(function (f) {
        if (f) f.querySelectorAll('[data-fermer]').forEach(function (b) { b.addEventListener('click', function () { fermer(f); }); });
    });
    function euros(c) { return (c / 100).toFixed(2).replace('.', ',').replace(',00', '') + ' €'; }
    function mmss(ms) { var s = Math.max(0, Math.ceil(ms / 1000)); return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); }

    // Avant toute offre : connexion, puis la règle (une seule fois).
    function avecRegle(action) {
        if (refusEnchere === 'connexion') { location.href = racine.dataset.connexionUrl; return; }
        if (refusEnchere === 'remise') { attenteRegle = action; ouvrir(feuilleRemise); return; }
        if (refusEnchere === 'conditions' || refusEnchere === 'carte') {
            attenteRegle = action; ouvrir(feuilleRegle);
            if (refusEnchere === 'carte') preparerCarte();
            return;
        }
        if (refusEnchere) { bulle(messageRefus(refusEnchere)); return; }
        action();
    }
    function messageRefus(cle) {
        return { vendeur: 'Tu ne peux pas enchérir sur tes propres articles.', impayes: 'Tu as gagné deux enchères sans payer : tu ne peux plus enchérir.', interdit: 'Ton compte ne peut pas enchérir.' }[cle] || 'Offre impossible.';
    }
    // Remise des articles : choix de l'acheteur pour ce live.
    racine.querySelectorAll('[data-ouvrir-remise]').forEach(function (b) { b.addEventListener('click', function () { ouvrir(feuilleRemise); }); });
    var formRemise = $e('[data-remise-form]');
    if (formRemise) {
        formRemise.querySelectorAll('[name=relay_point_id]').forEach(function (r) {
            r.addEventListener('change', function () { var m = formRemise.querySelector('[name=mode][value=relais]'); if (m) m.checked = true; });
        });
        formRemise.querySelectorAll('[name=nom],[name=telephone],[name=adresse],[name=code_postal],[name=ville]').forEach(function (c) {
            c.addEventListener('focus', function () { var m = formRemise.querySelector('[name=mode][value=livraison]'); if (m) m.checked = true; });
        });
        formRemise.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var erreur = $e('[data-remise-erreur]'), d = new FormData(formRemise), donnees = {};
            d.forEach(function (v, k) { donnees[k] = v; });
            var bouton = formRemise.querySelector('button:not([type=button])');
            if (bouton) bouton.disabled = true;
            poster(racine.dataset.remiseUrl, donnees).then(function (r) { return r.json(); }).then(function (j) {
                if (!j.ok) { erreur.textContent = j.message || 'Choix impossible.'; erreur.classList.remove('hidden'); return; }
                erreur.classList.add('hidden');
                bulle('✅ ' + j.choix);
                var pill = $e('[data-remise-pill]'); if (pill) pill.textContent = j.choix;
                fermer(feuilleRemise);
                if (refusEnchere === 'remise') refusEnchere = null;
                if (attenteRegle) { var a = attenteRegle; attenteRegle = null; a(); }
            }).catch(function () { erreur.textContent = 'Pas de connexion, réessaie.'; erreur.classList.remove('hidden'); })
              .finally(function () { if (bouton) bouton.disabled = false; });
        });
    }

    var regleOk = $e('[data-regle-ok]');
    var stripeCarte = null, elementsCarte = null;
    function regleAcceptee() {
        refusEnchere = null; fermer(feuilleRegle);
        if (attenteRegle) { var a = attenteRegle; attenteRegle = null; a(); }
    }
    function erreurCarte(t) { var el = $e('[data-carte-erreur]'); el.textContent = t; el.classList.toggle('hidden', !t); }
    function chargerStripe() {
        if (window.Stripe) return Promise.resolve();
        return new Promise(function (ok, ko) {
            var sc = document.createElement('script');
            sc.src = 'https://js.stripe.com/v3/'; sc.onload = ok; sc.onerror = ko;
            document.head.appendChild(sc);
        });
    }
    // Formulaire de carte Stripe dans la feuille (rien n'est débité).
    function preparerCarte() {
        $e('[data-carte-zone]').classList.remove('hidden');
        regleOk.textContent = 'Enregistrer ma carte et enchérir';
        if (elementsCarte) return;
        regleOk.disabled = true;
        var etape = 'serveur';
        Promise.all([
            chargerStripe().catch(function () { etape = 'stripe_js'; throw { code: 'stripe_js' }; }),
            poster(racine.dataset.cartePreparer).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw { code: j.code || ('http_' + r.status) }; return j; });
            })
        ])
            .then(function (res) {
                var j = res[1];
                stripeCarte = Stripe(j.cle);
                elementsCarte = stripeCarte.elements({ clientSecret: j.client_secret, appearance: { variables: { colorPrimary: '#0d9488', borderRadius: '12px' } } });
                $e('[data-carte-element]').innerHTML = '';
                elementsCarte.create('payment', { wallets: { applePay: 'never', googlePay: 'never' } }).mount($e('[data-carte-element]'));
                regleOk.disabled = false;
            })
            .catch(function (err) {
                erreurCarte('Le paiement est indisponible pour le moment. Réessaie dans un instant. (code : ' + ((err && (err.code || err.message)) || 'inconnu') + ')');
                regleOk.disabled = false; elementsCarte = null;
            });
    }
    if (regleOk) regleOk.addEventListener('click', function () {
        if (refusEnchere !== 'carte') {
            poster(racine.dataset.conditionsUrl).then(regleAcceptee);
            return;
        }
        if (!elementsCarte) { preparerCarte(); return; }
        regleOk.disabled = true; erreurCarte('');
        var libelle = regleOk.textContent; regleOk.textContent = 'Vérification de la carte…';
        stripeCarte.confirmSetup({ elements: elementsCarte, redirect: 'if_required', confirmParams: { return_url: location.href } })
            .then(function (res) {
                if (res.error) throw { message: res.error.message };
                return poster(racine.dataset.carteConfirmer, { setup_intent: res.setupIntent.id }).then(function (r) { return r.json(); });
            })
            .then(function (j) {
                if (!j.ok) throw { message: j.message };
                bulle('✅ Carte ' + j.carte + ' enregistrée');
                regleAcceptee();
            })
            .catch(function (err) { erreurCarte((err && err.message) || 'La carte n’a pas pu être enregistrée.'); })
            .finally(function () { regleOk.disabled = false; if (refusEnchere === 'carte') regleOk.textContent = libelle; });
    });

    // Offre en vol : l'écran montre tout de suite « Tu es en tête ✓ » et le
    // nouveau prix (seuil des 100 ms), sans attendre le serveur. Le serveur
    // reste la vérité : sa réponse remplace l'état local, et s'il refuse
    // (dépassé, trop bas, terminé) on revient à son état avec son message.
    // Pendant le trajet, les rafraîchissements partis AVANT la réponse sont
    // ignorés pour l'enchère (sinon l'affichage clignoterait en arrière).
    var offreEnVol = 0, genEnchere = 0;
    function etatOptimiste(e, montant) {
        var prix = montant ? Math.round(montant * 100) : e.minimum;
        var o = {};
        for (var k in e) o[k] = e[k];
        o.prix = prix; o.prix_texte = euros(prix);
        o.minimum = prix + (e.pas || 0); o.minimum_texte = euros(o.minimum);
        o.nb_offres = (e.nb_offres || 0) + 1;
        o.moi_en_tete = true; o.meneur = null;
        return o;
    }
    function envoyerOffre(montant) {
        if (!ench) return;
        var bouton = $e('[data-ench-offre]');
        if (offreEnVol) return;
        var avant = ench;
        offreEnVol++; genEnchere++;
        if (ench.statut === 'en_cours' && !ench.moi_en_tete) {
            afficherEnchere(etatOptimiste(ench, montant));
            if (navigator.vibrate) navigator.vibrate(15);
        }
        bouton.disabled = true;
        fermer(feuilleOffre);
        poster(racine.dataset.enchereBase + '/' + avant.id + '/offre', montant ? { montant: montant } : {})
            .then(function (r) { return r.json(); })
            .then(function (j) {
                offreEnVol--; genEnchere++;
                if (j.etat) afficherEnchere(j.etat); else if (!j.ok) afficherEnchere(avant);
                if (!j.ok && ['carte', 'remise', 'conditions'].indexOf(j.erreur) !== -1) {
                    refusEnchere = j.erreur; avecRegle(function () { envoyerOffre(montant); }); return;
                }
                if (!j.ok) bulle(j.message || 'Offre impossible.');
            })
            .catch(function () { offreEnVol--; genEnchere++; afficherEnchere(avant); bulle('Pas de connexion, réessaie.'); })
            .finally(function () { if (ench && ench.statut === 'en_cours' && !ench.moi_en_tete) bouton.disabled = false; });
    }

    // « Mon offre » : enchère en cours, ou pré-enchère avant le lancement.
    var formOffre = $e('[data-offre-form]'), champOffre = $e('[data-offre-montant]'), erreurOffre = $e('[data-offre-erreur]');
    var modeOffre = 'offre';
    function ouvrirOffre(mode) {
        modeOffre = mode;
        var min = mode === 'pre' ? Math.max(100, (pre && pre.max ? pre.max + 100 : 100)) : ench.minimum;
        $e('[data-offre-titre]').textContent = mode === 'pre' ? '🔨 Pré-enchère' : 'Mon offre';
        $e('[data-offre-aide]').textContent = mode === 'pre'
            ? 'Ton offre compte dès le lancement de l’enchère. Tu peux la changer avant.'
            : 'Minimum ' + euros(ench.minimum) + '. Tu peux proposer plus pour prendre de l’avance.';
        champOffre.value = (min / 100).toFixed(2).replace('.00', '');
        champOffre.min = min / 100;
        erreurOffre.classList.add('hidden');
        ouvrir(feuilleOffre);
        setTimeout(function () { champOffre.focus(); }, 300);
    }
    if (formOffre) {
        formOffre.querySelectorAll('[data-offre-plus]').forEach(function (b) {
            b.addEventListener('click', function () { champOffre.value = (parseFloat(champOffre.value || '0') + parseFloat(b.dataset.offrePlus)).toString(); });
        });
        formOffre.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var v = parseFloat(String(champOffre.value).replace(',', '.'));
            if (!v || v < 1) return;
            if (modeOffre === 'offre') { envoyerOffre(v); return; }
            poster(racine.dataset.preBase + '/' + pre.article_id + '/pre-enchere', { montant: v })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j.ok && ['carte', 'remise', 'conditions'].indexOf(j.erreur) !== -1) {
                        fermer(feuilleOffre); refusEnchere = j.erreur; avecRegle(function () { ouvrirOffre('pre'); }); return;
                    }
                    if (!j.ok) { erreurOffre.textContent = j.message || 'Impossible.'; erreurOffre.classList.remove('hidden'); return; }
                    fermer(feuilleOffre); bulle('✅ Pré-enchère enregistrée : ' + euros(Math.round(v * 100)));
                });
        });
    }
    var bOffre = $e('[data-ench-offre]');
    if (bOffre) bOffre.addEventListener('click', function () { avecRegle(function () { envoyerOffre(null); }); });
    var bPerso = $e('[data-ench-perso]');
    if (bPerso) bPerso.addEventListener('click', function () { avecRegle(function () { ouvrirOffre('offre'); }); });
    var bPre = $e('[data-pre-bouton]');
    if (bPre) bPre.addEventListener('click', function () { avecRegle(function () { ouvrirOffre('pre'); }); });

    // Vendeur : accepter / garder, mode d'un article, lancer.
    var bAcc = $e('[data-ench-accepter]'), bRef = $e('[data-ench-refuser]');
    if (bAcc) bAcc.addEventListener('click', function () { if (ench) poster(racine.dataset.enchereBase + '/' + ench.id + '/accepter').then(function () { bulle('✅ Vente acceptée, l’acheteur a 15 min pour payer'); }); });
    if (bRef) bRef.addEventListener('click', function () {
        demander('Garder l’article et refuser la meilleure offre ?', 'Garder').then(function (ok) { if (ok && ench) poster(racine.dataset.enchereBase + '/' + ench.id + '/refuser'); });
    });
    racine.querySelectorAll('[data-mode]').forEach(function (b) {
        b.addEventListener('click', function () {
            b.dataset.valeur = b.dataset.valeur === 'enchere' ? 'fixe' : 'enchere';
            poster(b.dataset.mode, { mode: b.dataset.valeur });
            var l = racine.querySelector('[data-lancer-ligne="' + b.dataset.listing + '"]');
            if (l) l.classList.toggle('hidden', b.dataset.valeur !== 'enchere');
        });
    });
    var formLancer = $e('[data-lancer-form]');
    function ouvrirLancer(listingId) {
        var b = racine.querySelector('[data-mode][data-listing="' + listingId + '"]');
        if (!formLancer || !b) return;
        formLancer.listing_id.value = listingId;
        // Prix de départ proposé = prix de l'annonce (le vendeur peut le baisser pour attirer).
        var prixAnnonce = Math.max(1, parseFloat(b.dataset.prix || '1'));
        formLancer.depart.value = Math.round(prixAnnonce * 2) / 2;
        $e('[data-lancer-prix-annonce]').textContent = prixAnnonce.toFixed(2).replace('.', ',').replace(',00', '') + ' €';
        $e('[data-lancer-article]').textContent = b.dataset.titre;
        $e('[data-lancer-erreur]').classList.add('hidden');
        ouvrir(feuilleLancer);
    }
    racine.querySelectorAll('[data-lancer-ligne]').forEach(function (b) {
        b.addEventListener('click', function () { ouvrirLancer(b.dataset.lancerLigne); });
    });
    var bOuvrirLancer = $e('[data-ouvrir-lancer]');
    if (bOuvrirLancer) bOuvrirLancer.addEventListener('click', function () { if (pre) ouvrirLancer(pre.article_id); });
    if (formLancer) formLancer.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var d = new FormData(formLancer);
        poster(racine.dataset.enchereBase, {
            listing_id: d.get('listing_id'), depart: d.get('depart'), pas: parseInt(d.get('pas'), 10),
            duree: parseInt(d.get('duree'), 10), mort_subite: d.get('mort_subite') === '1',
        }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j.ok) { var e = $e('[data-lancer-erreur]'); e.textContent = j.message || 'Impossible de lancer.'; e.classList.remove('hidden'); return; }
            fermer(feuilleLancer); feuille.classList.add('hidden');
            setTimeout(rafraichir, 150);
        });
    });

    function confettis() {
        var c2 = ['#14b8a6', '#f59e0b', '#ef4444', '#3b82f6', '#a855f7', '#22c55e'];
        for (var i = 0; i < 70; i++) {
            var c = document.createElement('i');
            c.style.cssText = 'position:fixed;top:-12px;z-index:95;width:8px;height:14px;border-radius:2px;pointer-events:none;left:' + (Math.random() * 100) + 'vw;background:' + c2[i % c2.length]
                + ';transition:transform ' + (1.6 + Math.random() * 1.6).toFixed(2) + 's linear, opacity .4s ' + '2.6s;';
            document.body.appendChild(c);
            requestAnimationFrame(function (el) { return function () { el.style.transform = 'translateY(110vh) rotate(720deg)'; el.style.opacity = '0'; }; }(c));
            setTimeout(function (el) { el.remove(); }, 3600, c);
        }
    }

    function afficherEnchere(e) {
        var ancien = ench;
        ench = e;
        var actif = e && ['en_cours', 'terminee', 'acceptee', 'payee'].indexOf(e.statut) !== -1;
        blocEnch.classList.toggle('hidden', !actif);
        if (blocEpingle && actif) blocEpingle.classList.add('hidden');
        if (!actif) return;

        fin = performance.now() + (e.fin_dans_ms || 0);
        if (e.article) {
            var photo = $e('[data-ench-photo]');
            if (photo.getAttribute('src') !== (e.article.photo || '')) photo.src = e.article.photo || '';
            $e('[data-ench-titre]').textContent = e.article.titre;
            $e('[data-ench-sous]').textContent = (e.article.etat ? e.article.etat + ' · ' : '') + e.nb_offres + ' offre' + (e.nb_offres > 1 ? 's' : '') + ' · protection acheteur';
        }
        var prix = $e('[data-ench-prix]');
        if (prix.textContent !== e.prix_texte) {
            prix.textContent = e.prix_texte;
            if (ancien && ancien.id === e.id) { prix.style.transform = 'scale(1.3)'; prix.style.color = '#5eead4'; setTimeout(function () { prix.style.transform = ''; prix.style.color = ''; }, 260); }
        }

        var nom = e.moi_en_tete ? 'Toi' : (e.meneur || '');
        var avatar = $e('[data-ench-avatar]');
        avatar.textContent = (e.statut === 'acceptee' || e.statut === 'payee') ? '🏆' : (nom ? nom.charAt(0).toUpperCase() : '🔨');
        avatar.style.background = e.moi_en_tete ? '#14b8a6' : couleurDe(nom || '?');
        var tete = $e('[data-ench-tete-texte]');
        if (e.statut === 'en_cours') tete.textContent = e.nb_offres ? (e.moi_en_tete ? 'Tu es en tête !' : nom + ' est en tête !') : 'Sois le premier à enchérir !';
        else if (e.statut === 'terminee') tete.textContent = 'Meilleure offre : ' + (e.moi_gagnant ? 'toi' : e.gagnant) + ' · le vendeur valide…';
        else tete.textContent = 'Vendu à ' + (e.moi_gagnant ? 'toi' : e.gagnant) + ' pour ' + e.prix_gagnant_texte;

        var bO = $e('[data-ench-offre]'), bP = $e('[data-ench-perso]'), payer = $e('[data-ench-payer]');
        var lien = e.payer_url || (e.paye ? e.commande_url : null);
        var enCours = e.statut === 'en_cours';
        if (bO) {
            bO.classList.toggle('hidden', vendeur || !!lien);
            bO.disabled = !enCours || e.moi_en_tete;
            $e('[data-ench-offre-texte]').textContent = !enCours ? (e.statut === 'terminee' ? 'Le vendeur valide la vente…' : 'Vendu') : (e.moi_en_tete ? 'Tu es en tête ✓' : 'Enchérir ' + e.minimum_texte);
        }
        if (bP) bP.classList.toggle('hidden', vendeur || !enCours);
        if (payer) {
            payer.classList.toggle('hidden', !lien); payer.classList.toggle('flex', !!lien);
            if (lien) { payer.href = lien; payer.textContent = e.au_panier ? '🧺 Dans ton panier du live' : (e.paye ? '✅ Payé · voir ma commande' : 'Payer ' + e.prix_gagnant_texte); }
        }
        var bv = $e('[data-ench-vendeur]');
        if (bv) { bv.classList.toggle('hidden', e.statut !== 'terminee'); bv.classList.toggle('flex', e.statut === 'terminee'); }

        // Gagné : confettis, puis « payé avec ta carte » ou invitation à payer (une seule fois).
        if ((e.payer_url || e.paye) && !dejaFete[e.id]) {
            dejaFete[e.id] = true;
            var titre = (e.article ? e.article.titre : 'L’article') + ' pour ' + e.prix_gagnant_texte;
            $e('[data-gagne-texte]').textContent = e.au_panier
                ? titre + '. 🧺 Ajouté à ton panier du live : ' + (e.debite_texte || '') + ' (protection acheteur comprise), payés en une fois avec ta carte ' + (e.carte || '') + ' à la fin du live.'
                : e.paye
                ? titre + '. ✅ ' + (e.debite_texte || '') + ' payés avec ta carte ' + (e.carte || '') + ' (protection acheteur incluse). Organise la remise avec le vendeur.'
                : titre + '. Ta carte n’a pas pu être débitée : paie dans les 15 minutes pour le garder.';
            $e('[data-gagne-payer]').href = e.paye ? e.commande_url : e.payer_url;
            $e('[data-gagne-payer]').textContent = e.paye ? 'Voir ma commande' : 'Payer maintenant';
            ouvrir(gagne); confettis();
            if (navigator.vibrate) navigator.vibrate([30, 60, 30]);
        }
    }

    // Chrono local, recalé à chaque réponse du serveur.
    minuteries.push(setInterval(function () {
        if (!ench || !blocEnch || blocEnch.classList.contains('hidden')) return;
        var c = $e('[data-ench-chrono]');
        if (ench.statut === 'en_cours') {
            var reste = fin - performance.now();
            c.textContent = mmss(reste);
            var urgent = reste <= 10000;
            c.style.color = urgent ? '#fca5a5' : ''; c.style.transform = urgent ? 'scale(1.15)' : ''; c.classList.toggle('animate-pulse', urgent);
        } else if (ench.statut === 'acceptee' && ench.payer_url && ench.paiement_limite_ms != null) {
            c.textContent = 'à payer · ' + mmss(ench.paiement_limite_ms);
            c.classList.remove('animate-pulse');
        } else { c.textContent = ench.statut === 'terminee' ? 'Terminé' : (ench.statut === 'payee' ? 'Vendu ✅' : ''); c.classList.remove('animate-pulse'); c.style.color = ''; c.style.transform = ''; }
    }, 200));

    function majPre(p, epingle) {
        pre = p;
        var bloc = $e('[data-pre]');
        if (!bloc) return;
        bloc.classList.toggle('hidden', !p); bloc.classList.toggle('flex', !!p);
        // Article aux enchères : pas d'achat immédiat.
        var formAchat = racine.querySelector('[data-acheter-form]');
        if (formAchat) formAchat.classList.toggle('hidden', !!(epingle && epingle.mode === 'enchere'));
        if (!p) return;
        $e('[data-pre-texte]').textContent = p.nb
            ? p.nb + ' pré-enchère' + (p.nb > 1 ? 's' : '') + ' · max ' + p.max_texte + (p.moi ? ' · la tienne : ' + euros(p.moi) : '')
            : 'L’enchère n’a pas encore commencé';
    }

    // --- ACHAT EN UN GESTE (carte enregistrée) ---------------------------------
    var feuilleAchat = $e('[data-feuille-achat]'), achatId = null, formAchatEnCours = null;
    if (feuilleAchat) feuilleAchat.querySelectorAll('[data-fermer]').forEach(function (b) { b.addEventListener('click', function () { fermer(feuilleAchat); }); });
    // Tous les boutons « Acheter » du live (article à l'écran et liste des articles).
    racine.addEventListener('submit', function (ev) {
        var f = ev.target;
        if (!f.action || f.action.indexOf(racine.dataset.achatBase + '/') === -1 || f.dataset.classique) return;
        ev.preventDefault();
        if (!racine.dataset.moi) { location.href = racine.dataset.connexionUrl; return; }
        var id = f.action.split('/').pop();
        formAchatEnCours = f;
        ouvrirAchat(id);
    }, true);
    function paiementClassique() {
        // Pas de carte enregistrée (ou remise en main propre impossible) : page de paiement habituelle.
        if (!formAchatEnCours) return;
        formAchatEnCours.dataset.classique = '1';
        HTMLFormElement.prototype.submit.call(formAchatEnCours);
    }
    function ouvrirAchat(id) {
        achatId = id;
        poster(racine.dataset.achatBase + '/' + id + '/devis').then(function (r) { return r.json(); }).then(function (j) {
            if (!j.ok) {
                if (j.raison === 'remise') { refusEnchere = 'remise'; avecRegle(function () { ouvrirAchat(id); }); return; }
                if (j.raison === 'carte') { paiementClassique(); return; }
                if (j.message) { bulle(j.message); return; }
                paiementClassique(); return;
            }
            $e('[data-achat-titre]').textContent = j.titre;
            $e('[data-achat-lignes]').innerHTML = j.lignes.map(function (l) {
                return '<div class="flex justify-between"><dt class="text-gray-600">' + echapper(l[0]) + '</dt><dd class="font-bold">' + echapper(l[1]) + '</dd></div>';
            }).join('');
            $e('[data-achat-total]').textContent = j.total_texte;
            $e('[data-achat-carte]').textContent = j.carte;
            $e('[data-achat-remise]').textContent = j.remise || '';
            $e('[data-achat-erreur]').classList.add('hidden');
            var payer = $e('[data-achat-payer]');
            payer.disabled = false; payer.textContent = 'Je le prends · ' + j.total_texte;
            var pan = $e('[data-achat-panier]'); pan.textContent = j.panier_texte || ''; pan.classList.toggle('hidden', !j.panier_texte);
            ouvrir(feuilleAchat);
        }).catch(function () { paiementClassique(); });
    }
    var bPayer = $e('[data-achat-payer]');
    if (bPayer) bPayer.addEventListener('click', function () {
        if (!achatId) return;
        bPayer.disabled = true; bPayer.textContent = 'Un instant…';
        poster(racine.dataset.achatBase + '/' + achatId + '/carte').then(function (r) { return r.json(); }).then(function (j) {
            if (j.ok) {
                fermer(feuilleAchat); confettis(); if (navigator.vibrate) navigator.vibrate([30, 60, 30]);
                bulle(j.message);
                setTimeout(rafraichir, 200);
                return;
            }
            if (j.paiement_url) { bulle(j.message); setTimeout(function () { location.href = j.paiement_url; }, 900); return; }
            var e = $e('[data-achat-erreur]'); e.textContent = j.message || 'Achat impossible.'; e.classList.remove('hidden');
        }).catch(function () { var e = $e('[data-achat-erreur]'); e.textContent = 'Pas de connexion, réessaie.'; e.classList.remove('hidden'); bPayer.disabled = false; });
    });

    // --- CADEAUX GRATUITS -----------------------------------------------------
    var blocCadeau = $e('[data-cadeau]'), cadeau = null, finCadeau = 0, cadeauFete = {};
    var feuilleCadeau = $e('[data-feuille-cadeau]');
    if (feuilleCadeau) feuilleCadeau.querySelectorAll('[data-fermer]').forEach(function (b) { b.addEventListener('click', function () { fermer(feuilleCadeau); }); });
    var bCadeau = $e('[data-ouvrir-cadeau]'), epingleCourant = null;
    if (bCadeau) bCadeau.addEventListener('click', function () {
        var lig = $e('[data-cadeau-epingle]');
        lig.classList.toggle('hidden', !epingleCourant); lig.classList.toggle('flex', !!epingleCourant);
        if (epingleCourant) $e('[data-cadeau-epingle-titre]').textContent = epingleCourant.titre;
        $e('[data-cadeau-erreur]').classList.add('hidden');
        ouvrir(feuilleCadeau);
    });
    var formCadeau = $e('[data-cadeau-form]');
    if (formCadeau) {
        formCadeau.avec_article.addEventListener('change', function () {
            if (formCadeau.avec_article.checked && epingleCourant && !formCadeau.titre.value) formCadeau.titre.value = epingleCourant.titre;
        });
        formCadeau.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var d = new FormData(formCadeau);
            poster(racine.dataset.cadeauBase, {
                titre: d.get('titre'), duree: parseInt(d.get('duree'), 10),
                listing_id: d.get('avec_article') && epingleCourant ? epingleCourant.id : null,
            }).then(function (r) { return r.json(); }).then(function (j) {
                if (!j.ok) { var e = $e('[data-cadeau-erreur]'); e.textContent = j.message || 'Impossible de lancer le cadeau.'; e.classList.remove('hidden'); return; }
                fermer(feuilleCadeau); formCadeau.reset(); setTimeout(rafraichir, 150);
            });
        });
    }
    var bParticiper = $e('[data-cadeau-participer]');
    if (bParticiper) bParticiper.addEventListener('click', function () {
        if (!cadeau) return;
        if (!racine.dataset.moi) { location.href = racine.dataset.connexionUrl; return; }
        bParticiper.disabled = true;
        poster(racine.dataset.cadeauBase + '/' + cadeau.id + '/participer').then(function (r) { return r.json(); }).then(function (j) {
            if (j.etat) afficherCadeau(j.etat);
            bulle(j.message);
            if (j.ok && navigator.vibrate) navigator.vibrate(15);
        }).catch(function () { bulle('Pas de connexion, réessaie.'); })
          .finally(function () { if (cadeau && cadeau.statut === 'ouvert' && !cadeau.moi_participe) bParticiper.disabled = false; });
    });
    function afficherCadeau(c) {
        cadeau = c;
        blocCadeau.classList.toggle('hidden', !c);
        if (!c) return;
        finCadeau = performance.now() + (c.fin_dans_ms || 0);
        $e('[data-cadeau-titre]').textContent = c.titre;
        var visuel = $e('[data-cadeau-visuel]');
        visuel.innerHTML = c.photo ? '<img src="' + echapper(c.photo) + '" alt="" class="h-full w-full object-cover">' : '🎁';
        var ouvert = c.statut === 'ouvert';
        $e('[data-cadeau-sous]').textContent = ouvert
            ? c.nb + ' participant' + (c.nb > 1 ? 's' : '') + (c.moi_participe ? ' · dont toi 🤞' : '')
            : (c.statut === 'tire' ? '🎉 ' + (c.moi_gagnant ? 'Tu as gagné !' : c.gagnant + ' a gagné !') : 'Pas de participant cette fois');
        bParticiper.classList.toggle('hidden', vendeur || !ouvert);
        bParticiper.disabled = c.moi_participe;
        bParticiper.textContent = c.moi_participe ? 'Tu participes 🤞' : 'Participer gratuitement 🎁';
        var contact = $e('[data-cadeau-contact]');
        contact.classList.toggle('hidden', !c.contact_url); contact.classList.toggle('block', !!c.contact_url);
        if (c.contact_url) contact.href = c.contact_url;
        if (c.moi_gagnant && !cadeauFete[c.id]) { cadeauFete[c.id] = true; confettis(); if (navigator.vibrate) navigator.vibrate([30, 60, 30]); }
    }
    minuteries.push(setInterval(function () {
        if (!cadeau || blocCadeau.classList.contains('hidden')) return;
        var ch = $e('[data-cadeau-chrono]');
        ch.textContent = cadeau.statut === 'ouvert' ? mmss(finCadeau - performance.now()) : '';
    }, 250));

    // --- État du live (toutes les 2,5 s) -------------------------------------    // --- État du live (toutes les 2,5 s) -------------------------------------
    function rafraichir() {
        if (!actif || !document.body.contains(racine)) return;
        var gen = typeof genEnchere === 'number' ? genEnchere : 0;
        fetch(racine.dataset.etatUrl + '?apres=' + dernier, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (etat) {
                if (etat.intervalle) intervalle = etat.intervalle;
                if (etat.exclu) { chat.innerHTML = '<p class="text-sm text-white/80">Vous ne pouvez plus participer à ce live.</p>'; return; }
                if (etat.statut !== racine.dataset.statut) { location.reload(); return; }
                racine.querySelector('[data-spectateurs]').textContent = etat.spectateurs;
                // Cœurs des autres spectateurs : on les fait s'envoler aussi.
                var nouveaux = etat.coeurs - coeursConnus;
                for (var i = 0; i < Math.min(nouveaux, 8); i++) envolerCoeur(i * 220);
                coeursConnus = Math.max(coeursConnus, etat.coeurs);
                etat.messages.forEach(function (m) { ajouterMessage(m); dernier = Math.max(dernier, m.id); });
                majEpingle(etat.epingle);
                // Offre partie ou revenue pendant ce rafraîchissement : son
                // état est plus récent que celui-ci, on ne le recouvre pas.
                if (!offreEnVol && gen === genEnchere) {
                    refusEnchere = etat.refus_enchere || null;
                    afficherEnchere(etat.enchere);
                }
                epingleCourant = etat.epingle || null;
                afficherCadeau(etat.cadeau || null);
                majPre(etat.pre_enchere, etat.epingle);
                majArticles(etat.articles);
            })
            .catch(function () {})
            .finally(function () { if (actif) setTimeout(rafraichir, intervalle); });
    }
    // Rythme donné par le serveur : plus lent quand il y a beaucoup de spectateurs.
    var intervalle = 2500;
    if (!modeReplay) rafraichir();

    // --- Replay : chat, cœurs et article présenté rejoués au bon moment -----------
    if (modeReplay) {
        var donnees = JSON.parse(racine.querySelector('[data-replay-donnees]').textContent || '{}');
        var msgs = donnees.messages || [], coeursR = donnees.coeurs || [], articles = donnees.articles || {};
        var v = racine.querySelector('[data-replay-video]');
        var boutonLecture = racine.querySelector('[data-replay-play]');
        var barre = racine.querySelector('[data-replay-barre]');
        var tempsEl = racine.querySelector('[data-replay-temps]');
        var dureeEl = racine.querySelector('[data-replay-duree]');
        var carte = racine.querySelector('[data-replay-epingle]');
        var iMsg = 0, iCoeur = 0, tPrec = 0, glisse = false;

        function fmt(sec) { sec = Math.max(0, Math.floor(sec || 0)); return Math.floor(sec / 60) + ':' + String(sec % 60).padStart(2, '0'); }
        function versChat(m, i) { return { id: 'r' + i, auteur: m.auteur, vendeur: m.vendeur, texte: m.texte, type: m.type }; }

        function majCarte(t) {
            var article = null;
            for (var i = msgs.length - 1; i >= 0; i--) {
                if (msgs[i].t <= t && msgs[i].type === 'epingle' && msgs[i].article && articles[msgs[i].article]) { article = msgs[i].article; break; }
            }
            if (!article) { carte.classList.add('hidden'); return; }
            var a = articles[article];
            carte.classList.remove('hidden');
            var photo = racine.querySelector('[data-replay-photo]');
            if (photo.getAttribute('src') !== (a.photo || '')) photo.src = a.photo || '';
            racine.querySelector('[data-replay-titre]').textContent = a.titre;
            racine.querySelector('[data-replay-prix]').textContent = a.prix;
            var lien = racine.querySelector('[data-replay-lien]');
            lien.href = a.lien;
            lien.textContent = a.vendu ? 'Vendu' : 'Voir';
            lien.classList.toggle('bg-gray-400', !!a.vendu);
        }

        // Retour en arrière ou saut : on reconstruit le chat jusqu'à cet instant.
        function reconstruire(t) {
            chat.innerHTML = '';
            iMsg = 0;
            while (iMsg < msgs.length && msgs[iMsg].t <= t) { ajouterMessage(versChat(msgs[iMsg], iMsg)); iMsg++; }
            iCoeur = 0;
            while (iCoeur < coeursR.length && coeursR[iCoeur].t <= t) iCoeur++;
            chat.scrollTop = chat.scrollHeight;
            majCarte(t);
            tPrec = t;
        }

        function avancer() {
            var t = v.currentTime;
            if (t < tPrec - 1 || t > tPrec + 5) { reconstruire(t); return; }
            while (iMsg < msgs.length && msgs[iMsg].t <= t) { ajouterMessage(versChat(msgs[iMsg], iMsg)); iMsg++; }
            while (iCoeur < coeursR.length && coeursR[iCoeur].t <= t) {
                for (var k = 0; k < Math.min(coeursR[iCoeur].n, 6); k++) envolerCoeur(k * 180);
                iCoeur++;
            }
            majCarte(t);
            tPrec = t;
            tempsEl.textContent = fmt(t);
            if (!glisse && v.duration) barre.value = Math.round(t / v.duration * 1000);
        }

        v.addEventListener('timeupdate', avancer);
        v.addEventListener('seeked', function () { reconstruire(v.currentTime); });
        v.addEventListener('loadedmetadata', function () { dureeEl.textContent = fmt(v.duration); });
        v.addEventListener('play', function () { boutonLecture.classList.add('hidden'); });
        v.addEventListener('pause', function () { boutonLecture.classList.remove('hidden'); boutonLecture.textContent = '▶'; });
        v.addEventListener('ended', function () { boutonLecture.classList.remove('hidden'); boutonLecture.textContent = '↻'; });
        v.addEventListener('error', function () {
            boutonLecture.classList.add('hidden');
            racine.querySelector('[data-replay-erreur]').classList.remove('hidden');
        });
        boutonLecture.addEventListener('click', function () { v.play().catch(function () {}); });
        v.addEventListener('click', function () { v.paused ? v.play().catch(function () {}) : v.pause(); });
        barre.addEventListener('input', function () { glisse = true; if (v.duration) tempsEl.textContent = fmt(barre.value / 1000 * v.duration); });
        barre.addEventListener('change', function () { glisse = false; if (v.duration) v.currentTime = barre.value / 1000 * v.duration; });

        reconstruire(0);
    }
})();
</script>

@if($live->enDirect())
<script>
(function () {
    var racine = document.querySelector('[data-live]');
    if (!racine) return;
    var video = racine.querySelector('[data-video]');
    var classeVideo = video.className;
    var zone = racine.querySelector('[data-zone-video]');
    var boutonSon = racine.querySelector('[data-son]');
    var vendeur = racine.dataset.vendeur === '1';
    var salle = null;
    // Spectateur : la connexion vit dans une « session » qui survit au
    // changement de page (mini-lecteur, resources/js/mini-live.js).
    var S = null;

    // Bibliothèque vidéo chargée par ce script lui-même : elle est prête
    // avant qu'on s'en serve, quelle que soit la façon d'ouvrir la page.
    function chargerLiveKit() {
        if (window.LivekitClient) return Promise.resolve(window.LivekitClient);
        if (!window.swpChargementLiveKit) {
            window.swpChargementLiveKit = new Promise(function (ok, ko) {
                var s = document.createElement('script');
                s.src = 'https://cdn.jsdelivr.net/npm/livekit-client@2.5.7/dist/livekit-client.umd.min.js';
                s.onload = function () { window.LivekitClient ? ok(window.LivekitClient) : ko(new Error('chargement')); };
                s.onerror = function () { window.swpChargementLiveKit = null; ko(new Error('chargement')); };
                document.head.appendChild(s);
            });
        }
        return window.swpChargementLiveKit;
    }

    function message(texte, attente) {
        var m = zone.querySelector('[data-video-message]');
        var roue = zone.querySelector('[data-video-roue]');
        if (m) m.textContent = texte;
        if (roue) roue.classList.toggle('hidden', !attente);
        video.classList.add('hidden');
        zone.classList.remove('hidden');
    }

    // Affichage en plein écran (le mini-lecteur a le sien).
    var vuePage = {
        message: message,
        video: function () { video.classList.remove('hidden'); zone.classList.add('hidden'); },
        son: function (bloque) { boutonSon.classList.toggle('hidden', !bloque); },
    };
    function vue() { return S ? S.vue : vuePage; }

    // Reprise de l'image après une interruption (appel, fenêtre système,
    // retour dans l'appli) : sans ça, l'image restait figée.
    window.swpReprendreVideo = function () {
        if (video.srcObject && video.paused) video.play().catch(function () {});
    };
    document.addEventListener('visibilitychange', function () { if (!document.hidden && window.swpReprendreVideo) window.swpReprendreVideo(); });
    window.addEventListener('focus', function () { if (window.swpReprendreVideo) window.swpReprendreVideo(); });

    function afficherVideo(piste, miroir) {
        piste.attach(video);
        video.style.transform = miroir ? 'scaleX(-1)' : '';
        vue().video();
    }

    function jeton() {
        return fetch(racine.dataset.jetonUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { j.statut = r.status; return j; }); });
    }

    function connecter(LK, acces) {
        // adaptiveStream choisit la qualité selon la taille de l'écran. Par défaut
        // il compte en « points » et non en pixels réels : sur un téléphone
        // (écran 3× plus fin), il prenait la version basse définition → image floue.
        salle = new LK.Room({
            adaptiveStream: { pixelDensity: 'screen' },
            dynacast: true,
            publishDefaults: {
                // Vente en direct : on garde la netteté (les détails de l'article)
                // plutôt que la fluidité quand le réseau faiblit.
                videoEncoding: { maxBitrate: 4000000, maxFramerate: 30 },
                videoSimulcastLayers: [LK.VideoPresets.h360, LK.VideoPresets.h720],
                degradationPreference: 'maintain-resolution',
            },
        });
        var maSalle = salle, maSession = S;
        window.swpLiveSalle = salle;
        if (maSession) maSession.salle = salle;
        // Session fermée entre-temps (autre page, ✕…) : on ne touche plus à rien.
        function morte() { return maSession ? maSession.ferme : window.swpLiveSalle !== maSalle; }
        salle.on(LK.RoomEvent.TrackSubscribed, function (piste) {
            if (morte()) return;
            if (piste.kind === 'video') afficherVideo(piste, false);
            if (piste.kind === 'audio') {
                // Le son vit dans le conteneur du mini-lecteur : il survit au changement de page.
                var el = piste.attach(); el.style.display = 'none';
                (maSession && window.swpMiniLive ? window.swpMiniLive.sons() : document.body).appendChild(el);
                if (maSession) maSession.sons.push(el);
            }
        });
        salle.on(LK.RoomEvent.TrackUnsubscribed, function (piste) {
            piste.detach();
            if (morte()) return;
            if (piste.kind === 'video' && !vendeur) vue().message('Le vendeur a coupé sa caméra… elle revient sûrement 🙂', true);
        });
        salle.on(LK.RoomEvent.AudioPlaybackStatusChanged, function () {
            if (!morte()) vue().son(!maSalle.canPlaybackAudio);
        });
        salle.on(LK.RoomEvent.Reconnecting, function () { if (!vendeur && !morte()) vue().message('Connexion instable, on se reconnecte…', true); });
        salle.on(LK.RoomEvent.Reconnected, function () { if (!vendeur && !morte() && video.srcObject) vue().video(); });
        salle.on(LK.RoomEvent.Disconnected, function () {
            if (vendeur || morte()) return;
            if (maSession && maSession.etat === 'mini' && maSession.vue.coupure) maSession.vue.coupure();
            else vue().message('Vidéo interrompue. Rechargez la page.', false);
        });
        return salle.connect(acces.url, acces.jeton).then(function () {
            if (morte()) return;
            vue().son(!salle.canPlaybackAudio);
            if (!vendeur && !video.srcObject) vue().message('Le vendeur prépare sa caméra…', true);
        });
    }

    boutonSon.addEventListener('click', function () {
        var s = S ? S.salle : salle;
        if (s) s.startAudio().then(function () { boutonSon.classList.add('hidden'); });
    });

    if (!vendeur) {
        var enCours = window.swpLiveEnCours;
        if (enCours && !enCours.ferme && String(enCours.id) === racine.dataset.live) {
            // Retour depuis le mini-lecteur : même connexion, même vidéo.
            S = enCours;
            if (window.swpMiniLive) window.swpMiniLive.rentrer(S);
            video.replaceWith(S.video);
            video = S.video;
            video.className = classeVideo;
            video.style.transform = '';
            S.vue = vuePage; S.etat = 'plein'; S.quitte = false;
            salle = S.salle;
            if (video.srcObject) vuePage.video();
            else vuePage.message('Connexion au direct…', true);
            vuePage.son(!!(S.salle && S.salle.canPlaybackAudio === false));
            if (video.srcObject) video.play().catch(function () {});
            return;
        }
        if (enCours && !enCours.ferme) enCours.fermer();

        S = {
            id: racine.dataset.live,
            url: location.pathname,
            etatUrl: racine.dataset.etatUrl,
            nom: racine.dataset.miniNom || '',
            mini: racine.dataset.mini === '1',
            salle: null, video: video, vue: vuePage, etat: 'plein',
            quitte: false, ferme: false, sons: [],
        };
        var session = S;
        S.fermer = function () {
            if (session.ferme) return;
            session.ferme = true;
            if (window.swpLiveEnCours === session) window.swpLiveEnCours = null;
            if (window.swpLiveSalle === session.salle) window.swpLiveSalle = null;
            try { if (session.salle) session.salle.disconnect(); } catch (e) {}
            session.sons.forEach(function (el) { el.remove(); });
            if (window.swpMiniLive) window.swpMiniLive.fermer(session);
        };
        window.swpLiveEnCours = S;

        message('Connexion au direct…', true);
        Promise.all([chargerLiveKit(), jeton()]).then(function (r) {
            if (session.ferme) return;
            var LK = r[0], acces = r[1];
            if (acces.statut === 503) { message('La vidéo arrive très bientôt 🎥', false); return; }
            if (acces.statut === 403) { message('Vous ne pouvez plus regarder ce live.', false); session.fermer(); return; }
            if (acces.statut !== 200) { message('Vidéo indisponible pour le moment.', false); return; }
            return connecter(LK, acces);
        }).catch(function () { if (!session.ferme) message('Impossible de lancer la vidéo. Vérifiez votre connexion puis rechargez la page.', false); });
        return;
    }

    // Vendeur : la caméra démarre sur un geste (exigé par l'iPhone).
    var bouton = racine.querySelector('[data-camera]');
    if (!bouton) return;
    chargerLiveKit().catch(function () {});
    var avant = false;
    bouton.addEventListener('click', function () {
        bouton.disabled = true;
        bouton.textContent = 'Démarrage…';
        var LK;
        Promise.all([chargerLiveKit(), jeton()]).then(function (r) {
            LK = r[0];
            var acces = r[1];
            if (acces.statut === 503) throw new Error('La vidéo n’est pas encore configurée sur le serveur.');
            if (acces.statut !== 200) throw new Error('Accès vidéo refusé.');
            return connecter(LK, acces);
        }).then(function () {
            return LK.createLocalTracks({ audio: true, video: { facingMode: 'environment', resolution: LK.VideoPresets.h1080.resolution } });
        }).then(function (pistes) {
            pistes.forEach(function (p) {
                salle.localParticipant.publishTrack(p);
                if (p.kind === 'video') afficherVideo(p, false);
            });
            var outils = racine.querySelector('[data-outils-camera]');
            outils.classList.remove('hidden'); outils.classList.add('flex');
            // Caméra allumée : l'écran d'attente disparaît, le fil du chat apparaît.
            var attente = racine.querySelector('[data-attente-camera]');
            if (attente) attente.classList.add('hidden');
            racine.querySelector('[data-chat]').classList.remove('hidden');
            // La caméra tourne : on lance l'enregistrement du replay (si activé).
            if (racine.dataset.enregistrerUrl) {
                fetch(racine.dataset.enregistrerUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } })
                    .then(function (r) { return r.json(); })
                    .then(function (j) {
                        var rec = racine.querySelector('[data-rec]');
                        if (!rec) return;
                        if (j && j.enregistre) { rec.classList.remove('hidden'); return; }
                        // Le vendeur sait tout de suite qu'il n'y aura pas de replay.
                        rec.textContent = '⚠️ Non enregistré';
                        rec.classList.remove('hidden');
                    })
                    .catch(function () {});
            }
            outils.querySelector('[data-retourner]').onclick = function () {
                avant = !avant;
                var pv = pistes.find(function (p) { return p.kind === 'video'; });
                pv.restartTrack({ facingMode: avant ? 'user' : 'environment' }).then(function () { video.style.transform = avant ? 'scaleX(-1)' : ''; });
            };
            var micro = outils.querySelector('[data-micro]');
            micro.onclick = function () {
                var allume = salle.localParticipant.isMicrophoneEnabled;
                salle.localParticipant.setMicrophoneEnabled(!allume).then(function () {
                    micro.textContent = allume ? '🔇' : '🎙️';
                    micro.setAttribute('aria-label', allume ? 'Rallumer le micro' : 'Couper le micro');
                });
            };
        }).catch(function (e) {
            bouton.disabled = false;
            bouton.textContent = 'Réessayer';
            // Sans caméra, le vendeur garde quand même la main sur son chat.
            racine.querySelector('[data-chat]').classList.remove('hidden');
            alert((e && e.message && e.message !== 'chargement') ? e.message : 'Impossible d’activer la caméra. Autorisez la caméra et le micro pour ce site, puis réessayez.');
        });
    });
})();
</script>
@endif
@endsection
