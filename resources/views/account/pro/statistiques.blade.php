@extends('layouts.app')

@section('title', 'Mes statistiques — Swap’Îles')
@section('robots', 'noindex, nofollow')

@section('content')
@php
    $n = fn ($v) => number_format((int) $v, 0, ',', ' ');
    $max = max(1, (int) $annonces->max('vues'));
    $tuiles = [
        ['👀', 'Vues de mes annonces', $totaux['vues']],
        ['🏬', 'Visites de ma boutique', $totaux['visites']],
        ['❤️', 'Mises en favori', $totaux['favoris']],
        ['💬', 'Conversations', $totaux['conversations']],
    ];
@endphp
<div class="mx-auto max-w-4xl space-y-6 px-4 py-8">
    <div>
        <a href="{{ route('account.pro.ventes') }}" class="text-sm font-semibold text-teal-700 hover:underline">← Espace professionnel</a>
        <h1 class="mt-2 text-2xl font-extrabold text-gray-900">📊 Mes statistiques</h1>
        <p class="mt-1 text-sm text-gray-600">Ce que vos annonces attirent sur Swap’Îles. Chiffres anonymes : vous voyez combien, jamais qui.</p>
    </div>

    {{-- Période --}}
    <div class="inline-flex rounded-2xl bg-gray-100 p-1" role="group" aria-label="Période">
        @foreach(\App\Support\StatistiquesPro::PERIODES as $p)
            <a href="{{ route('account.pro.stats', ['jours' => $p]) }}" @if($p === $jours) aria-current="true" @endif
               class="inline-flex min-h-11 items-center rounded-xl px-4 text-sm font-bold {{ $p === $jours ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                {{ $p }} derniers jours
            </a>
        @endforeach
    </div>

    {{-- Totaux --}}
    <section aria-label="Totaux" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach($tuiles as [$icone, $libelle, $valeur])
            <div class="rounded-2xl border border-gray-100 bg-white p-4 shadow-sm">
                <p class="text-xs font-semibold text-gray-500"><span aria-hidden="true">{{ $icone }}</span> {{ $libelle }}</p>
                <p class="mt-1 text-2xl font-extrabold text-gray-900">{{ $n($valeur) }}</p>
            </div>
        @endforeach
    </section>
    <p class="-mt-3 text-xs text-gray-500">{{ $n($totaux['messages']) }} message{{ $totaux['messages'] > 1 ? 's' : '' }} reçu{{ $totaux['messages'] > 1 ? 's' : '' }} · {{ $n($totaux['en_ligne']) }} annonce{{ $totaux['en_ligne'] > 1 ? 's' : '' }} en ligne · depuis le {{ \Illuminate\Support\Carbon::parse($depuis)->format('d/m/Y') }}</p>

    {{-- Par annonce --}}
    <section class="overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm" aria-labelledby="titre-annonces">
        <div class="border-b border-gray-100 p-4 sm:p-5">
            <h2 id="titre-annonces" class="font-extrabold text-gray-900">Par annonce</h2>
            <p class="text-sm text-gray-500">Les plus vues en premier.</p>
        </div>

        @if($annonces->isEmpty())
            <p class="p-5 text-sm text-gray-500">Aucune annonce en ligne pour l’instant. <a href="{{ route('account.listings.create') }}" class="font-semibold text-teal-700 underline">Publier une annonce</a></p>
        @else
            <ul class="divide-y divide-gray-100">
                @foreach($annonces as $a)
                    <li class="p-4 sm:px-5">
                        <div class="flex items-start justify-between gap-3">
                            <a href="{{ route('listings.show', $a->id) }}" class="min-w-0 font-semibold text-gray-900 hover:text-teal-700">
                                <span class="line-clamp-1">{{ $a->titre }}</span>
                            </a>
                            <span class="shrink-0 text-sm font-bold text-gray-900">{{ number_format($a->prix, 2, ',', ' ') }} €</span>
                        </div>
                        <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                            <div class="h-full rounded-full bg-teal-500" style="width: {{ round($a->vues / $max * 100) }}%"></div>
                        </div>
                        <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-gray-600">
                            <span>👀 <strong class="text-gray-900">{{ $n($a->vues) }}</strong> vue{{ $a->vues > 1 ? 's' : '' }}</span>
                            <span>❤️ <strong class="text-gray-900">{{ $n($a->favoris) }}</strong> favori{{ $a->favoris > 1 ? 's' : '' }}</span>
                            <span>💬 <strong class="text-gray-900">{{ $n($a->conversations) }}</strong> conversation{{ $a->conversations > 1 ? 's' : '' }}</span>
                            @if($a->statut === 'sold')<span class="font-semibold text-emerald-700">✅ Vendue</span>@endif
                        </p>
                        @if($a->statut === 'published' && $a->vues >= 20 && $a->favoris === 0 && $a->conversations === 0)
                            <p class="mt-1.5 text-xs text-amber-800">💡 Beaucoup vue, mais ni favori ni message : essayez un prix un peu plus bas ou de meilleures photos.</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
