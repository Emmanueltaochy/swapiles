@extends('layouts.app')

@section('title', 'Mes affiches — Swap\'Îles')

@section('content')
<section class="bg-gray-50 min-h-screen py-6 sm:py-10">
    <div class="max-w-4xl mx-auto px-4">
        <a href="{{ route('account.relay.dashboard') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-teal-700 hover:underline">← Mon espace relais</a>

        <h1 class="mt-3 text-2xl sm:text-3xl font-extrabold text-gray-900">🖨️ Mes affiches à imprimer</h1>
        <p class="mt-2 text-gray-600">Montrez à vos clients que vous êtes point relais. Chaque affiche porte le nom de votre commerce, vos horaires et un QR code vers l’appli Swap’Îles.</p>

        @if($points->count() > 1)
            <div class="mt-4 flex flex-wrap gap-2" role="group" aria-label="Choisir le point relais">
                @foreach($points as $p)
                    <a href="{{ route('account.relay.affiches', ['point' => $p->id]) }}"
                       @if($p->is($point)) aria-current="page" @endif
                       class="min-h-11 inline-flex items-center rounded-xl border px-4 text-sm font-semibold {{ $p->is($point) ? 'border-teal-600 bg-teal-50 text-teal-800' : 'border-gray-200 bg-white text-gray-700 hover:border-teal-400' }}">
                        {{ $p->name }}
                    </a>
                @endforeach
            </div>
        @endif

        <div class="mt-4 rounded-2xl border border-teal-100 bg-teal-50 p-4 text-sm text-teal-900">
            <p class="font-bold">Pour bien imprimer</p>
            <ul class="mt-1 list-disc space-y-0.5 pl-5">
                <li>Imprimez en <strong>taille réelle (100 %)</strong>, en couleur si possible.</li>
                <li>Pas d’imprimante A3 ? Envoyez le PDF à une papeterie ou une imprimerie près de chez vous.</li>
                <li>Une information à corriger (horaires, adresse) ? Écrivez-nous à <a href="mailto:contact@swapiles.com" class="font-semibold underline">contact@swapiles.com</a>.</li>
            </ul>
        </div>

        <div class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-2">
            @foreach($affiches as $cle => $a)
                @php $lien = route('account.relay.affiche', [$point, $cle]); @endphp
                <article class="flex flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm" data-affiche="{{ $cle }}">
                    <div class="bg-gray-100 p-4">
                        <div data-apercu-a4 data-largeur="{{ \App\Support\AffichesRelais::pixels($a['l']) }}" data-hauteur="{{ \App\Support\AffichesRelais::pixels($a['h']) }}"
                             class="mx-auto overflow-hidden rounded-lg bg-white shadow {{ $a['h'] > $a['l'] ? 'max-w-[220px]' : '' }}" aria-hidden="true">
                            <iframe src="{{ route('account.relay.affiche', [$point, $cle, 'vue' => 'html']) }}" loading="lazy" tabindex="-1" title="Aperçu : {{ $a['titre'] }}"
                                    style="width:{{ \App\Support\AffichesRelais::pixels($a['l']) }}px;height:{{ \App\Support\AffichesRelais::pixels($a['h']) }}px;border:0;transform-origin:0 0;display:block;pointer-events:none;"></iframe>
                        </div>
                    </div>
                    <div class="flex flex-1 flex-col p-4">
                        <h2 class="text-lg font-extrabold text-gray-900">{{ $a['titre'] }}</h2>
                        <p class="text-sm font-semibold text-teal-700">{{ $a['format'] }}</p>
                        <p class="mt-2 flex-1 text-sm text-gray-600">{{ $a['conseil'] }}</p>
                        <a href="{{ $lien }}" data-apercu-appli="{{ route('account.relay.affiche', [$point, $cle, 'vue' => 'apercu']) }}" data-turbo="false"
                           class="mt-4 inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-teal-700 px-4 text-sm font-bold text-white hover:bg-teal-800">
                            Télécharger le PDF
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>
@endsection
