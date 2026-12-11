@extends('layouts.app')

@section('title', $user->name . ' — Profil vendeur' . ($user->territoire ? ' ' . $user->territoire : '') . ' | Swap\'Îles')
@section('meta_description', 'Découvrez le dressing de ' . $user->name . ' sur Swap’Îles : ' . $publishedListingsCount . ' article' . ($publishedListingsCount > 1 ? 's' : '') . ' en vente, ' . $soldListingsCount . ' vendu' . ($soldListingsCount > 1 ? 's' : '') . '. Achat, vente et échange de seconde main dans les îles.')

@php
    $personSchema = array_filter([
        '@type' => 'Person',
        '@id' => route('profiles.show', $user) . '#seller',
        'name' => $user->name,
        'url' => route('profiles.show', $user),
        'image' => $user->avatar ? (\Illuminate\Support\Str::startsWith($user->avatar, 'http') ? $user->avatar : url($user->avatar)) : null,
        'address' => $user->territoire ? ['@type' => 'PostalAddress', 'addressRegion' => $user->territoire, 'addressCountry' => 'FR'] : null,
    ]);

    if ($reviewsCount > 0 && (float) ($user->rating ?? 0) > 0) {
        $personSchema['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => number_format((float) $user->rating, 1, '.', ''),
            'reviewCount' => $reviewsCount,
            'bestRating' => '5',
            'worstRating' => '1',
        ];
    }

    $profilePageSchema = [
        '@type' => 'ProfilePage',
        'mainEntity' => $personSchema,
    ];
@endphp

@push('structured_data')
<script type="application/ld+json">
{!! json_encode(['@context' => 'https://schema.org'] + $profilePageSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
</script>
@endpush

@section('content')

{{-- En-tête profil --}}
<section class="bg-white border-b border-gray-100">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-5 sm:py-6">
        <a href="{{ url()->previous() }}" class="text-sm font-semibold text-gray-500 hover:text-teal-700">← Retour</a>

        <div class="mt-4 flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex gap-4 sm:gap-5">
                @if($user->avatar)
                    {{-- Toucher la photo l'agrandit (comme Instagram). --}}
                    <button type="button" data-photo-agrandir
                            class="h-20 w-20 sm:h-24 sm:w-24 shrink-0 overflow-hidden rounded-2xl bg-teal-100 focus:outline-none focus-visible:ring-4 focus-visible:ring-teal-300"
                            aria-label="Agrandir la photo de {{ $user->name }}">
                        <img src="{{ \App\Support\Vignette::avatar($user->avatar) }}" alt="{{ $user->name }}" class="h-full w-full object-cover">
                    </button>

                    <div data-photo-grande hidden role="dialog" aria-modal="true" aria-label="Photo de {{ $user->name }}"
                         class="fixed inset-0 z-[10000] flex flex-col items-center justify-center bg-black/95 p-6">
                        {{-- Grande photo : chargée seulement à l'ouverture du zoom. --}}
                        <img src="{{ $user->avatar }}" alt="{{ $user->name }}" loading="lazy"
                             class="max-h-[75vh] w-full max-w-sm rounded-3xl object-contain shadow-2xl">
                        <p class="mt-4 text-base font-bold text-white">{{ $user->name }}</p>
                        <button type="button" data-photo-fermer
                                class="absolute right-4 top-[max(1rem,env(safe-area-inset-top))] grid h-11 w-11 place-items-center rounded-full bg-white/15 text-2xl text-white"
                                aria-label="Fermer">×</button>
                    </div>
                    <script>
                        (function () {
                            // Une seule écoute pour tout le site (navigation Turbo).
                            if (window.swpPhotoProfil) return;
                            window.swpPhotoProfil = true;
                            function fermer() {
                                document.querySelectorAll('[data-photo-grande]').forEach(function (v) { v.hidden = true; });
                                document.documentElement.style.overflow = '';
                            }
                            document.addEventListener('click', function (e) {
                                if (e.target.closest('[data-photo-agrandir]')) {
                                    var vue = document.querySelector('[data-photo-grande]');
                                    if (vue) { vue.hidden = false; document.documentElement.style.overflow = 'hidden'; }
                                    return;
                                }
                                var vue = e.target.closest('[data-photo-grande]');
                                // On ferme en touchant le fond ou la croix, pas la photo.
                                if (vue && (e.target === vue || e.target.closest('[data-photo-fermer]'))) fermer();
                            });
                            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') fermer(); });
                            document.addEventListener('turbo:before-render', fermer);
                        })();
                    </script>
                @else
                    <div class="grid h-20 w-20 sm:h-24 sm:w-24 shrink-0 place-items-center overflow-hidden rounded-2xl bg-teal-100 text-3xl font-bold text-teal-800">
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    </div>
                @endif

                <div class="min-w-0">
                    <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">{{ $user->name }}</h1>
                    @if(\App\Support\VendeurFondateur::est($user))<div class="mt-1">@include('partials.badge-fondateur', ['vendeur' => $user])</div>@endif
                    @if(\App\Support\ComptePro::estPro($user))
                        <p class="mt-1 inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-bold text-indigo-700">🏬 Vendeur professionnel</p>
                        <p class="mt-1 text-xs text-gray-500">{{ $user->pro_raison_sociale }} · SIRET {{ \App\Support\ComptePro::siret($user->pro_siret) }}@if($user->pro_adresse) · {{ $user->pro_adresse }}@endif</p>
                    @endif
                    @if($user->bio)
                        <p class="mt-1 max-w-xl whitespace-pre-line break-words text-sm text-gray-700">{{ $user->bio }}</p>
                    @endif
                    @if(\App\Support\Vacances::enVacances($user))
                        <p class="mt-2 inline-block rounded-xl bg-amber-50 px-3 py-1.5 text-sm text-amber-900 ring-1 ring-amber-200">
                            🌴 <strong>En vacances</strong> · de retour le {{ \App\Support\Vacances::retour($user) }}
                            @if($user->vacances_message)<span class="block text-xs italic">« {{ $user->vacances_message }} »</span>@endif
                        </p>
                    @endif

                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-500">
                        <span>⭐ {{ number_format((float) $user->rating, 1, ',', ' ') }}</span>
                        <span>· {{ $reviewsCount }} avis</span>
                        <span>· {{ number_format($soldListingsCount, 0, ',', ' ') }} vendue{{ $soldListingsCount > 1 ? 's' : '' }}</span>
                    </div>

                    <div class="mt-1.5 flex flex-wrap gap-1.5">@include('partials.badge-reponse', ['vendeur' => $user])@include('partials.remise-lot', ['vendeur' => $user])</div>

                    <p class="mt-1 text-sm font-semibold text-gray-900">
                        👥 <span data-abonnes-de="{{ $user->id }}">{{ number_format($followersCount, 0, ',', ' ') }} abonné{{ $followersCount > 1 ? 's' : '' }}</span>
                    </p>

                    @php
                        $profilePct = $user->profileCompletion();
                        $profileComplete = $profilePct >= 100;
                        $isOwnProfile = auth()->check() && auth()->id() === $user->id;
                    @endphp
                    <div class="mt-3 flex flex-wrap gap-2 text-xs font-medium">
                        @if(($dressingRank ?? null))
                            <a href="{{ route('dressings.top') }}"
                               class="rounded-full bg-gradient-to-r from-teal-500 to-emerald-500 px-2.5 py-1 font-bold text-white shadow-sm hover:opacity-90"
                               title="Classement des meilleurs dressings">
                                🏆 Top {{ $dressingRank }} des dressings
                            </a>
                        @endif
                        @if($profileComplete)
                            <span class="rounded-full bg-gradient-to-r from-amber-400 to-yellow-500 px-2.5 py-1 font-bold text-white shadow-sm">🏆 Profil complet</span>
                        @endif
                        @if($user->ambassadeur_at && \App\Support\ParrainageService::actifPour($user))
                            <span class="rounded-full bg-emerald-600 px-2.5 py-1 font-bold text-white shadow-sm" title="A fait découvrir Swap’Îles à au moins {{ config('referral.palier_ambassadeur') }} membres">💚 Ambassadeur</span>
                        @endif
                        <span class="rounded-full bg-teal-50 px-2.5 py-1 text-teal-700">✅ Membre vérifié</span>
                        @if($user->territoire)
                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-600">📍 {{ $user->territoire }}</span>
                        @endif
                        <span class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-600">📅 Depuis {{ $user->created_at->format('Y') }}</span>
                    </div>
                </div>
            </div>

            {{-- Actions --}}
            @php $iBlockedThem = auth()->check() && auth()->id() !== $user->id && auth()->user()->hasBlocked($user); @endphp
            <div class="flex flex-wrap gap-2 sm:shrink-0">
                @if(auth()->check() && auth()->id() !== $user->id)
                    @unless($iBlockedThem)
                        <a href="{{ route('account.messages.show.general', $user) }}" class="flex-1 sm:flex-none rounded-xl bg-teal-600 px-5 py-2.5 text-center text-sm font-semibold text-white transition hover:bg-teal-700">💬 Message</a>
                    @endunless
                @elseif(!auth()->check())
                    <a href="{{ route('login') }}" class="flex-1 sm:flex-none rounded-xl bg-teal-600 px-5 py-2.5 text-center text-sm font-semibold text-white transition hover:bg-teal-700">💬 Message</a>
                @endif

                @auth
                    @if(auth()->id() !== $user->id)
                        @include('partials.follow-button', ['seller' => $user, 'classes' => 'flex-1 sm:flex-none px-5 py-2.5 text-sm'])

                        @include('partials.report', [
                            'action' => route('reports.user', $user),
                            'label' => 'ce membre',
                            'align' => 'right',
                        ])

                        <form method="POST" action="{{ route('users.block.toggle', $user) }}">
                            @csrf
                            <button class="rounded-xl border {{ $iBlockedThem ? 'border-teal-200 bg-teal-50 text-teal-700 hover:bg-teal-100' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }} px-4 py-2.5 text-sm font-semibold transition">
                                {{ $iBlockedThem ? '✓ Débloquer' : '🚫 Bloquer' }}
                            </button>
                        </form>
                    @endif
                @else
                    @include('partials.follow-button', ['seller' => $user, 'classes' => 'flex-1 sm:flex-none px-5 py-2.5 text-sm'])
                @endauth
            </div>
        </div>

        @if(session('block_status'))
            @php $bs = session('block_status'); @endphp
            <div class="mt-4 rounded-xl border px-4 py-3 text-sm {{ $bs['blocked'] ? 'border-gray-200 bg-gray-50 text-gray-700' : 'border-teal-100 bg-teal-50 text-teal-800' }}">
                {{ $bs['blocked']
                    ? '🚫 ' . $bs['name'] . ' a été bloqué. Vous ne recevrez plus ses messages.'
                    : '✓ ' . $bs['name'] . ' a été débloqué.' }}
            </div>
        @endif
        @if(session('report_sent'))
            <div class="mt-4 rounded-xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                ✅ Merci, votre signalement a bien été transmis à notre équipe.
            </div>
        @endif
        @if(session('error'))
            <div class="mt-4 rounded-xl border border-red-100 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ session('error') }}
            </div>
        @endif

        {{-- Vitrine des vendeurs pros : horaires, adresse, carte, contact. --}}
        @if(\App\Support\ComptePro::estPro($user))
            @include('partials.vitrine-pro', ['pro' => $user])
            @if($isOwnProfile)
                <p class="mt-2 text-right text-xs"><a href="{{ route('account.pro.vitrine') }}" class="font-semibold text-teal-700 hover:underline">✏️ Modifier ma vitrine</a></p>
            @endif
        @endif

        {{-- Stats --}}
        <div class="mt-6 grid grid-cols-4 gap-2 sm:gap-3">
            @foreach([
                ['v' => number_format($publishedListingsCount, 0, ',', ' '), 'l' => 'annonces'],
                ['v' => number_format($soldListingsCount, 0, ',', ' '), 'l' => 'vendues'],
                ['v' => number_format($totalViewsCount, 0, ',', ' '), 'l' => 'vues'],
                ['v' => number_format($totalFavoritesCount, 0, ',', ' '), 'l' => 'favoris'],
            ] as $stat)
                <div class="rounded-xl border border-gray-100 bg-gray-50 p-3 text-center">
                    <p class="text-lg font-bold text-gray-900">{{ $stat['v'] }}</p>
                    <p class="mt-0.5 text-xs text-gray-500">{{ $stat['l'] }}</p>
                </div>
            @endforeach
        </div>

        {{-- Suivre un dressing, comme sur un réseau social. --}}
        @if($isOwnProfile)
            <div class="mt-6 rounded-2xl border border-teal-100 bg-gradient-to-br from-teal-50 to-emerald-50 p-4 sm:p-5" data-partager-dressing>
                <h2 class="text-base font-extrabold text-gray-900">📣 Faites grandir votre dressing</h2>
                <p class="mt-1 text-sm text-gray-700">
                    Partagez votre dressing Swap'Îles sur Instagram, TikTok, Facebook ou WhatsApp.
                    Chaque personne qui vous suit est <strong>prévenue à chaque nouvel article</strong> que vous publiez —
                    plus vous avez d'abonnés, plus vous vendez vite.
                </p>
                <div class="mt-3">
                    @include('partials.share-buttons', [
                        'shareBase' => route('profiles.show', $user),
                        'shareText' => "Venez suivre mon dressing sur Swap'Îles 🌴 : vous serez prévenus dès que je publie un nouvel article !",
                        'campaign' => 'dressing_' . $user->id,
                    ])
                </div>
            </div>
        @elseif(! $iBlockedThem && ! (auth()->check() && auth()->user()->suit($user)))
            <p class="mt-4 rounded-xl bg-teal-50 px-4 py-3 text-sm text-teal-900" data-invitation-suivre>
                🔔 <strong>Suivez ce dressing</strong> : vous serez prévenu dès que {{ $user->name }} publie un nouvel article.
            </p>
        @endif

        {{-- Barre de complétion du profil (visible par le propriétaire uniquement) --}}
        @if($isOwnProfile && ! $profileComplete)
            @php
                $checklist = $user->profileChecklistItems();
                $checklistUrls = [
                    'avatar' => route('account.profile.edit'),
                    'phone' => route('account.profile.edit'),
                    'address' => route('account.addresses.edit'),
                    'payments' => route('stripe.connect.activate'),
                    'listing' => route('account.listings.create'),
                ];
            @endphp
            <div class="mt-6 rounded-2xl border border-amber-200 bg-amber-50/60 p-4 sm:p-5">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-extrabold text-gray-900">🏆 Complétez votre profil</h2>
                        <p class="mt-0.5 text-sm text-gray-600">Atteignez 100 % et débloquez le badge <strong>« Profil complet »</strong> affiché à tous les acheteurs — un gage de confiance qui fait vendre plus vite&nbsp;!</p>
                    </div>
                    <div class="shrink-0 text-right">
                        <span class="text-2xl font-black text-amber-600">{{ $profilePct }}%</span>
                    </div>
                </div>

                <div class="mt-3 h-3 w-full overflow-hidden rounded-full bg-amber-100">
                    <div class="h-full rounded-full bg-gradient-to-r from-amber-400 to-yellow-500 transition-all" style="width: {{ max(4, $profilePct) }}%;"></div>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach($checklist as $item)
                        @if($item['done'])
                            <div class="flex items-center gap-2 rounded-xl bg-white/70 px-3 py-2 text-sm">
                                <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-emerald-500 text-xs text-white">✓</span>
                                <span class="font-semibold text-gray-500 line-through">{{ $item['label'] }}</span>
                            </div>
                        @elseif($item['key'] === 'email')
                            <form method="POST" action="{{ route('verification.send') }}">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2 rounded-xl border border-amber-200 bg-white px-3 py-2 text-left text-sm transition hover:border-amber-400 hover:bg-amber-50">
                                    <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full border-2 border-amber-300 text-xs text-amber-500">+</span>
                                    <span><span class="font-bold text-gray-900">{{ $item['label'] }}</span><br><span class="text-xs text-gray-500">{{ $item['hint'] }} — renvoyer l'e-mail</span></span>
                                </button>
                            </form>
                        @else
                            <a href="{{ $checklistUrls[$item['key']] ?? route('account.profile.edit') }}"
                               class="flex items-center gap-2 rounded-xl border border-amber-200 bg-white px-3 py-2 text-sm transition hover:border-amber-400 hover:bg-amber-50">
                                <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full border-2 border-amber-300 text-xs text-amber-500">+</span>
                                <span><span class="font-bold text-gray-900">{{ $item['label'] }}</span><br><span class="text-xs text-gray-500">{{ $item['hint'] }}</span></span>
                            </a>
                        @endif
                    @endforeach
                </div>
            </div>
        @elseif($isOwnProfile && $profileComplete)
            <div class="mt-6 rounded-2xl border border-amber-200 bg-gradient-to-r from-amber-50 to-yellow-50 p-4 text-center">
                <p class="text-sm font-bold text-gray-900">🏆 Bravo, votre profil est complet à 100 %&nbsp;! Le badge « Profil complet » est visible par tous les acheteurs.</p>
            </div>
        @endif
    </div>
</section>

{{-- Onglets --}}
<section class="sticky top-0 z-30 border-b border-gray-100 bg-white">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex gap-5 overflow-x-auto whitespace-nowrap no-scrollbar sm:gap-6">
            <a href="{{ route('profiles.show', $user) }}" class="shrink-0 whitespace-nowrap border-b-2 py-4 text-sm font-semibold {{ $activeTab === 'annonces' ? 'border-teal-600 text-teal-700' : 'border-transparent text-gray-400 hover:text-gray-600' }}">Annonces</a>
            @php $replaysProfil = ($lives ?? collect())->where('statut', 'termine'); @endphp
            @if($replaysProfil->isNotEmpty())
                <a href="{{ route('profiles.show', ['user' => $user, 'tab' => 'replays']) }}" class="shrink-0 whitespace-nowrap border-b-2 py-4 text-sm font-semibold {{ $activeTab === 'replays' ? 'border-teal-600 text-teal-700' : 'border-transparent text-gray-400 hover:text-gray-600' }}">🎬 Replays <span class="text-xs font-bold opacity-70">{{ $replaysProfil->count() }}</span></a>
            @endif
            <a href="{{ route('profiles.show', ['user' => $user, 'tab' => 'about']) }}" class="shrink-0 whitespace-nowrap border-b-2 py-4 text-sm font-semibold {{ $activeTab === 'about' ? 'border-teal-600 text-teal-700' : 'border-transparent text-gray-400 hover:text-gray-600' }}">À propos</a>
            <a href="{{ route('profiles.show', ['user' => $user, 'tab' => 'reviews']) }}" class="shrink-0 whitespace-nowrap border-b-2 py-4 text-sm font-semibold {{ $activeTab === 'reviews' ? 'border-teal-600 text-teal-700' : 'border-transparent text-gray-400 hover:text-gray-600' }}">Avis</a>
        </div>
    </div>
</section>

<section class="bg-gray-50 min-h-screen py-6 sm:py-8">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">

        @if(auth()->id() === $user->id)
            <div class="mb-5">@include('partials.incitation-lot', ['vendeur' => $user])</div>
        @endif

        @if($activeTab === 'about')
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <div class="lg:col-span-2 rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                    <h2 class="text-lg font-bold text-gray-900">À propos de {{ $user->name }}</h2>
                    <div class="mt-5 grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-4">
                            <p class="text-sm text-gray-500">Territoire</p>
                            <p class="mt-0.5 font-semibold text-gray-900">{{ $user->territoire ?? 'Non renseigné' }}</p>
                        </div>
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-4">
                            <p class="text-sm text-gray-500">Membre depuis</p>
                            <p class="mt-0.5 font-semibold text-gray-900">{{ $user->created_at->format('m/Y') }}</p>
                        </div>
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-4">
                            <p class="text-sm text-gray-500">Annonces en ligne</p>
                            <p class="mt-0.5 font-semibold text-gray-900">{{ number_format($publishedListingsCount, 0, ',', ' ') }}</p>
                        </div>
                        <div class="rounded-xl border border-gray-100 bg-gray-50 p-4">
                            <p class="text-sm text-gray-500">Note vendeur</p>
                            <p class="mt-0.5 font-semibold text-gray-900">⭐ {{ number_format((float) $user->rating, 1, ',', ' ') }}</p>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                    <h2 class="text-lg font-bold text-gray-900">Confiance</h2>
                    <div class="mt-4 space-y-2.5 text-sm text-gray-600">
                        <p>✅ Profil actif sur Swap'Îles</p>
                        <p>💬 Messagerie intégrée</p>
                        <p>🛡️ Paiement sécurisé selon les annonces</p>
                        <p>🌍 Expédition inter-îles selon les annonces</p>
                    </div>
                </div>
            </div>

        @elseif($activeTab === 'replays' && $replaysProfil->isNotEmpty())
            <h2 class="mb-4 text-lg font-bold text-gray-900">{{ $replaysProfil->count() }} replay{{ $replaysProfil->count() > 1 ? 's' : '' }} de live</h2>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @foreach($replaysProfil as $live)
                    @include('live.partials.vignette-replay', ['live' => $live])
                @endforeach
            </div>
        @elseif($activeTab === 'reviews')
            <div class="max-w-3xl rounded-2xl border border-gray-100 bg-white p-5 sm:p-6 shadow-sm">
                <h2 class="text-lg font-bold text-gray-900">Avis ({{ $reviewsCount }})</h2>
                @forelse($reviews as $review)
                    <div class="mt-4 border-t border-gray-100 pt-4">
                        <p class="font-semibold text-gray-900">⭐ {{ number_format((float) ($review->rating ?? 0), 1, ',', ' ') }}</p>
                        <p class="mt-1 text-gray-600">{{ $review->comment ?? 'Aucun commentaire.' }}</p>
                    </div>
                @empty
                    <div class="mt-5 rounded-xl border border-dashed border-gray-200 bg-gray-50 p-8 text-center">
                        <div class="text-5xl" aria-hidden="true">⭐</div>
                        <p class="mt-3 font-semibold text-gray-900">Aucun avis pour le moment</p>
                        <p class="mt-1 text-gray-500">Les avis apparaîtront après les transactions.</p>
                    </div>
                @endforelse
            </div>

        @else
            @include('live.partials.profil', ['lives' => $lives])
            <div class="mb-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-teal-600">Dressing</p>
                <h2 class="text-xl sm:text-2xl font-bold text-gray-900">{{ number_format($listings->total(), 0, ',', ' ') }} annonce{{ $listings->total() > 1 ? 's' : '' }} en ligne</h2>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-3 sm:gap-5" data-defilement-infini data-page-suivante="{{ $listings->nextPageUrl() }}">
                @forelse($listings as $listing)
                    <a href="{{ route('listings.show', $listing) }}" class="group overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm transition hover:shadow-md">
                        <div class="relative aspect-[3/4] overflow-hidden bg-gray-100">
                            @if($listing->images->first())
                                <img src="{{ \App\Support\Vignette::url($listing->images->first()->url) }}" alt="{{ $listing->title }}" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-500 group-hover:scale-105">
                            @else
                                <div class="grid h-full w-full place-items-center text-5xl text-gray-300" aria-hidden="true">📦</div>
                            @endif
                            @if(($listing->requires_online_payment ?? false))
                                <span class="absolute left-2 top-2 rounded-full bg-teal-700 px-2.5 py-1 text-[11px] font-semibold text-white">🛡️ Protégé</span>
                            @endif
                        </div>
                        <div class="p-3">
                            <p class="line-clamp-1 text-sm font-medium text-gray-900">{{ $listing->title }}</p>
                            <p class="mt-0.5 line-clamp-1 text-xs text-gray-400">
                                {{ $listing->resumeCaracteristiques() }}
                            </p>
                            <p class="mt-1 text-sm font-bold text-gray-900">
                                @if($listing->price > 0){{ number_format($listing->price, 0, ',', ' ') }} €@else<span class="text-green-600">Gratuit</span>@endif
                            </p>
                        </div>
                    </a>
                @empty
                    <div class="col-span-full rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center">
                        <div class="text-5xl" aria-hidden="true">🌴</div>
                        <h3 class="mt-3 text-lg font-bold text-gray-900">Aucune annonce en ligne</h3>
                    </div>
                @endforelse
            </div>

            @if($listings->hasPages())
                <div class="mt-10" data-pagination>{{ $listings->links() }}</div>
            @endif
        @endif

    </div>
</section>

@include('partials.barre-lot', ['vendeur' => $user])
@endsection
