@extends('layouts.app')

@section('title', 'Portefeuille — Swap\'Îles')

@section('content')
<section class="bg-gray-50 min-h-screen py-10">
    <div class="max-w-lg mx-auto px-4">
        <div class="rounded-3xl border border-gray-100 bg-white p-6 text-center shadow-sm">
            @if($expire)
                <p class="text-4xl" aria-hidden="true">⏳</p>
                <h1 class="mt-3 text-xl font-extrabold text-gray-900">Le lien Stripe a expiré</h1>
                <p class="mt-2 text-gray-600">Retournez dans l’appli Swap’Îles et appuyez de nouveau sur « Activer mon portefeuille ».</p>
            @else
                <p class="text-4xl" aria-hidden="true">✅</p>
                <h1 class="mt-3 text-xl font-extrabold text-gray-900">C’est envoyé à Stripe</h1>
                <p class="mt-2 text-gray-600">Retournez dans l’appli Swap’Îles : votre portefeuille s’y met à jour (la vérification peut prendre quelques minutes).</p>
            @endif
            <a href="{{ route('account.wallet.index') }}" class="mt-5 inline-flex rounded-2xl bg-teal-600 px-5 py-3 font-extrabold text-white hover:bg-teal-700">Voir mon portefeuille</a>
        </div>
    </div>
</section>
@endsection
