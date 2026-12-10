@extends('layouts.app')

@section('title', 'Mon espace relais — Swap\'Îles')

@section('content')
@php $aRemettre = $toHandOver->count() + $toReturn->count(); @endphp
<section class="bg-gray-50 min-h-screen py-10 {{ $charteAJour && $aRemettre ? 'pb-44 lg:pb-10' : '' }}">
    <div class="max-w-4xl mx-auto px-4">

        <h1 class="text-3xl font-extrabold text-gray-900">🏪 Mon espace relais</h1>
        <p class="mt-2 text-gray-500">
            Gère les colis Swap'Îles : {{ $points->pluck('name')->implode(', ') }}
        </p>
        <p class="mt-1 text-xs text-gray-400">
            <a href="{{ route('account.relay.password') }}" class="font-semibold text-teal-700 underline-offset-2 hover:underline">🔑 Choisir ou changer mon mot de passe</a>
        </p>

        <a href="{{ route('account.relay.affiches') }}" data-lien-affiches
           class="mt-4 flex items-center gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm hover:border-teal-400">
            <span class="text-2xl" aria-hidden="true">🖨️</span>
            <span class="min-w-0 flex-1">
                <span class="block font-bold text-gray-900">Mes affiches à imprimer</span>
                <span class="block text-sm text-gray-500">Vitrine, comptoir, autocollants et flyers à votre nom, avec QR code.</span>
            </span>
            <span class="text-teal-700 font-bold" aria-hidden="true">→</span>
        </a>

        @if(session('status'))
            <div class="mt-5 rounded-2xl bg-emerald-50 border border-emerald-100 p-4 text-sm font-semibold text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        {{-- Point relais validé mais pas encore sur la carte (charte à accepter). --}}
        @php $enAttente = $points->where('is_active', false); @endphp
        @if($enAttente->isNotEmpty())
            <div class="mt-5 rounded-2xl bg-teal-50 border border-teal-100 p-4 text-sm text-teal-900">
                🎉 <strong>Bienvenue !</strong> {{ $enAttente->pluck('name')->implode(', ') }} {{ $enAttente->count() > 1 ? 'sont validés' : 'est validé' }}.
                Accepte la charte ci-dessous : ton commerce apparaîtra aussitôt sur la carte des points relais.
            </div>
        @endif

        @error('charte')
            <div class="mt-5 rounded-2xl bg-red-50 border border-red-100 p-4 text-sm font-semibold text-red-700">{{ $message }}</div>
        @enderror

        {{-- Charte à accepter avant de gérer les colis --}}
        @unless($charteAJour)
            <div id="charte" class="mt-6 rounded-3xl border-2 border-amber-300 bg-amber-50 p-5 sm:p-6">
                <h2 class="text-lg font-extrabold text-gray-900">📝 Accepte la charte des points relais</h2>
                <p class="mt-1 text-sm text-gray-700">Une seule fois : ce sont les règles entre ton commerce et Swap’Îles (rémunération, délai de garde, responsabilités). Tant qu’elle n’est pas acceptée, tu ne peux pas valider de colis.</p>

                <details class="mt-4 rounded-2xl bg-white p-4">
                    <summary class="cursor-pointer font-bold text-teal-800">Lire la charte</summary>
                    <div class="mt-4">@include('relay.partials.charte-texte')</div>
                </details>

                <form method="POST" action="{{ route('account.relay.charte') }}" class="mt-4 space-y-3">
                    @csrf
                    <p class="text-sm font-semibold text-gray-800">Pour tes factures (facultatif, modifiable plus tard)</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label for="raison_sociale" class="block text-xs font-semibold text-gray-600">Raison sociale</label>
                            <input id="raison_sociale" name="raison_sociale" maxlength="160" value="{{ old('raison_sociale', $points->first()->raison_sociale) }}"
                                   class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2.5 text-sm focus:border-teal-500 focus:ring-teal-500">
                        </div>
                        <div>
                            <label for="siret" class="block text-xs font-semibold text-gray-600">SIRET (14 chiffres)</label>
                            <input id="siret" name="siret" inputmode="numeric" maxlength="17" value="{{ old('siret', $points->first()->siret) }}"
                                   class="mt-1 w-full rounded-xl border border-gray-300 px-3 py-2.5 text-sm focus:border-teal-500 focus:ring-teal-500 @error('siret') border-red-500 @enderror">
                            @error('siret')<p class="mt-1 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="assujetti_tva" value="1" @checked(old('assujetti_tva', $points->first()->assujetti_tva)) class="rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                        Mon commerce facture la TVA
                    </label>
                    <label class="flex items-start gap-2 text-sm font-semibold text-gray-900">
                        <input type="checkbox" name="accepte" value="1" required class="mt-0.5 rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                        J’ai lu et j’accepte la charte des points relais, y compris le mandat d’autofacturation.
                    </label>
                    @error('accepte')<p class="text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                    <button class="w-full sm:w-auto rounded-xl bg-teal-700 hover:bg-teal-800 text-white font-bold px-5 py-3 text-sm">J’accepte la charte</button>
                </form>
            </div>
        @endunless

        {{-- Remise express : on tape le code que montre l'acheteur, le colis est
             retrouvé tout seul (parmi « à remettre » et « à rendre »). En haut sur
             ordinateur, fixé en bas de l'écran sur téléphone (au-dessus du menu). --}}
        @if($charteAJour && $aRemettre)
            <form method="POST" action="{{ route('account.relay.pickup.code') }}" data-retrait-express
                  class="fixed inset-x-3 z-40 rounded-3xl border border-emerald-100 bg-white/95 p-3 shadow-[0_8px_30px_-6px_rgba(15,23,42,.35)] backdrop-blur lg:static lg:mt-6 lg:p-5 lg:shadow-sm"
                  style="bottom:calc(84px + env(safe-area-inset-bottom))">
                @csrf
                <label for="code-retrait-express" class="block px-1 text-sm font-bold text-gray-900">📤 L’acheteur est là ? Saisis son code de retrait</label>
                <div class="mt-2 flex gap-2">
                    <input id="code-retrait-express" name="code_retrait" required maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false"
                           value="{{ old('code_retrait') }}" placeholder="ABC234" aria-describedby="code-retrait-aide"
                           class="h-[52px] min-w-0 flex-1 rounded-2xl border-2 px-4 text-center text-2xl font-extrabold uppercase tracking-[.3em] focus:border-emerald-500 focus:ring-emerald-500 {{ $errors->has('code_retrait') ? 'border-red-500' : 'border-gray-200' }}">
                    <button data-swp-confirme="relais-remettre" class="h-[52px] shrink-0 rounded-2xl bg-emerald-600 px-5 text-base font-extrabold text-white hover:bg-emerald-700">Remettre</button>
                </div>
                @error('code_retrait')
                    <p class="mt-2 px-1 text-sm font-semibold text-red-600" role="alert">{{ $message }}</p>
                @else
                    <p id="code-retrait-aide" class="mt-1.5 px-1 text-xs text-gray-500">{{ $aRemettre }} colis en attente · le bon colis est retrouvé automatiquement.</p>
                @enderror
            </form>
        @endif

        {{-- Solde --}}
        <div class="mt-6 rounded-3xl border border-teal-100 bg-teal-50/50 p-6">
            <p class="text-sm font-semibold text-teal-700">Ton solde Swap'Îles</p>
            <p class="mt-1 text-4xl font-extrabold text-teal-800">{{ number_format($soldes['a_verser'], 2, ',', ' ') }} €</p>
            <p class="mt-1 text-sm text-teal-700">à verser · {{ number_format($soldes['verse'], 2, ',', ' ') }} € déjà versés · {{ $collectedCount }} colis remis · {{ number_format((float) config('pricing.relay_merchant_fee', 1), 0, ',', ' ') }} € par colis</p>
            <p class="mt-2 text-xs text-teal-700/80">Virement au début de chaque mois dès {{ number_format((float) config('relais.versement_minimum', 10), 0, ',', ' ') }} € de solde. <a href="{{ route('relay.charte') }}" class="inline-flex min-h-11 items-center font-semibold underline">Charte des points relais</a></p>
        </div>

        {{-- À réceptionner --}}
        <div class="mt-8">
            <h2 class="text-lg font-extrabold text-gray-900">📥 Colis à réceptionner ({{ $toReceive->count() }})</h2>
            <p class="text-sm text-gray-500">Le vendeur t'apporte le colis. Confirme sa réception pour prévenir l'acheteur.</p>

            <div class="mt-3 space-y-3">
                @forelse($toReceive as $t)
                    <div class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-bold text-gray-900">{{ $t->listing->title ?? 'Article' }}</p>
                                <p class="text-sm text-gray-500">Vendeur : {{ $t->seller->name ?? '—' }} · pour {{ $t->buyer->name ?? '—' }}</p>
                            </div>
                            <form method="POST" action="{{ route('account.relay.deposit', $t) }}" class="shrink-0">
                                @csrf
                                @method('PATCH')
                                <button data-swp-confirme="relais-recu" class="min-h-12 rounded-xl bg-teal-700 hover:bg-teal-800 text-white font-bold px-4 text-sm">
                                    Colis reçu
                                </button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="rounded-2xl bg-white border border-gray-100 p-4 text-sm text-gray-400">Aucun colis en attente de dépôt.</p>
                @endforelse
            </div>
        </div>

        {{-- À remettre --}}
        <div class="mt-8">
            <h2 class="text-lg font-extrabold text-gray-900">📤 Colis à remettre ({{ $toHandOver->count() }})</h2>
            <p class="text-sm text-gray-500">L'acheteur vient chercher son colis. Demande-lui son <strong>code de retrait</strong> à 6 caractères.</p>

            <div class="mt-3 space-y-3">
                @forelse($toHandOver as $t)
                    <div class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
                        <div class="flex flex-wrap items-end justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-bold text-gray-900">{{ $t->listing->title ?? 'Article' }}</p>
                                <p class="text-sm text-gray-500">Acheteur : {{ $t->buyer->name ?? '—' }}</p>
                            </div>
                            <form method="POST" action="{{ route('account.relay.pickup', $t) }}" class="flex items-end gap-2">
                                @csrf
                                @method('PATCH')
                                <div>
                                    <label for="code-{{ $t->id }}" class="block text-xs font-semibold text-gray-600">Code de retrait</label>
                                    <input id="code-{{ $t->id }}" name="pickup_code" required maxlength="12" autocomplete="off"
                                           placeholder="Ex : ABC234"
                                           class="mt-1 h-12 w-36 rounded-xl border border-gray-300 px-3 text-sm font-bold uppercase tracking-widest focus:border-teal-500 focus:ring-teal-500 @error('pickup_code') border-red-500 @enderror">
                                </div>
                                <button data-swp-confirme="relais-remettre" class="min-h-12 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-4 text-sm">
                                    Remettre
                                </button>
                            </form>
                        </div>
                        @error('pickup_code')<p class="mt-2 text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                    </div>
                @empty
                    <p class="rounded-2xl bg-white border border-gray-100 p-4 text-sm text-gray-400">Aucun colis à remettre pour le moment.</p>
                @endforelse
            </div>
        </div>

        {{-- Délai de garde dépassé : à rendre au vendeur --}}
        @if($toReturn->isNotEmpty())
            <div class="mt-8">
                <h2 class="text-lg font-extrabold text-gray-900">↩️ Colis à rendre au vendeur ({{ $toReturn->count() }})</h2>
                <p class="text-sm text-gray-500">L’acheteur ne les a pas retirés à temps. Rends-les au vendeur quand il passe (vérifie son nom). Si l’acheteur vient avant, tu peux encore les lui remettre avec son code ci-dessus.</p>
                <div class="mt-3 space-y-3">
                    @foreach($toReturn as $t)
                        <div class="rounded-2xl border border-amber-100 bg-white p-4 shadow-sm">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-bold text-gray-900">{{ $t->listing->title ?? 'Article' }}</p>
                                    <p class="text-sm text-gray-500">Vendeur : {{ $t->seller->name ?? '—' }}</p>
                                </div>
                                {{-- « Rendu au vendeur » rangé dans ⋯, loin de « Remettre » :
                                     deux gestes opposés ne doivent pas se toucher. --}}
                                <details class="account-menu relative shrink-0">
                                    <summary class="grid h-12 w-12 cursor-pointer list-none place-items-center rounded-xl bg-gray-100 text-lg font-bold text-gray-700 hover:bg-gray-200 [&::-webkit-details-marker]:hidden" aria-label="Autres actions pour ce colis">⋯</summary>
                                    <div class="absolute right-0 top-14 z-20 w-60 rounded-2xl border border-gray-100 bg-white p-2 shadow-xl">
                                        <form method="POST" action="{{ route('account.relay.return', $t) }}" onsubmit="return confirm('Confirmer que le vendeur a récupéré son colis ?')">
                                            @csrf
                                            @method('PATCH')
                                            <button class="flex min-h-12 w-full items-center rounded-xl px-3 text-left text-sm font-bold text-amber-800 hover:bg-amber-50">↩️ Rendu au vendeur</button>
                                        </form>
                                    </div>
                                </details>
                            </div>
                            <form method="POST" action="{{ route('account.relay.pickup', $t) }}" class="mt-3 flex items-end gap-2">
                                @csrf
                                @method('PATCH')
                                <div>
                                    <label for="code-r-{{ $t->id }}" class="block text-xs font-semibold text-gray-600">L’acheteur est venu ? Code de retrait</label>
                                    <input id="code-r-{{ $t->id }}" name="pickup_code" required maxlength="12" autocomplete="off" placeholder="Ex : ABC234"
                                           class="mt-1 h-12 w-36 rounded-xl border border-gray-300 px-3 text-sm font-bold uppercase tracking-widest focus:border-teal-500 focus:ring-teal-500">
                                </div>
                                <button data-swp-confirme="relais-remettre" class="min-h-12 rounded-xl border-2 border-emerald-600 text-emerald-700 font-bold px-4 text-sm">Remettre</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Historique récent --}}
        @if($recentCollected->isNotEmpty())
            <div class="mt-8">
                <h2 class="text-lg font-extrabold text-gray-900">✅ Colis remis récemment</h2>
                <div class="mt-3 divide-y divide-gray-100 rounded-2xl border border-gray-100 bg-white">
                    @foreach($recentCollected as $t)
                        <div class="flex items-center justify-between gap-3 p-4 text-sm">
                            <span class="min-w-0 truncate text-gray-700">{{ $t->listing->title ?? 'Article' }} — {{ $t->relay_status === 'returned' ? 'rendu au vendeur' : ($t->buyer->name ?? '—') }}</span>
                            <span class="shrink-0 font-semibold text-teal-700">+{{ number_format((float) $t->relay_merchant_fee, 2, ',', ' ') }} €</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Relevés mensuels (autofactures) --}}
        @if($releves->isNotEmpty())
            <div class="mt-8">
                <h2 class="text-lg font-extrabold text-gray-900">🧾 Mes relevés</h2>
                <p class="text-sm text-gray-500">Un relevé par mois (facture établie pour toi si ton SIRET est renseigné).</p>
                <div class="mt-3 divide-y divide-gray-100 rounded-2xl border border-gray-100 bg-white">
                    @foreach($releves as $r)
                        <div class="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
                            <div class="min-w-0">
                                <p class="font-semibold text-gray-900">{{ ucfirst($r['mois']->locale('fr')->translatedFormat('F Y')) }}@if($points->count() > 1) · {{ $r['point']->name }}@endif</p>
                                <p class="text-gray-500">{{ $r['colis'] }} colis · {{ number_format($r['total'], 2, ',', ' ') }} € · {{ $r['versement']?->verse_at ? 'versé le ' . $r['versement']->verse_at->format('d/m/Y') . ((float) $r['versement']->retenue > 0 ? ' · retenue ' . number_format((float) $r['versement']->retenue, 2, ',', ' ') . ' €' : '') : 'à verser' }}</p>
                            </div>
                            <a href="{{ route('account.relay.releve', [$r['point'], $r['mois']->format('Y-m')]) }}" data-apercu-appli="{{ route('account.relay.releve', [$r['point'], $r['mois']->format('Y-m'), 'vue' => 'apercu']) }}" data-turbo="false" class="inline-flex min-h-11 shrink-0 items-center rounded-xl border border-gray-200 px-3 font-semibold text-teal-700 hover:border-teal-400">Télécharger (PDF)</a>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>
@endsection
