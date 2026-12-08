{{-- « Continuer avec Apple / Google / Facebook ». Dans l'appli, ils restent cachés
     tant que la version installée ne sait pas ouvrir le navigateur du téléphone
     (le script connexion-appli.js les révèle et prend la main). --}}
@php
    $appli = \App\Support\ConnexionSociale::dansAppli();
    $cache = $appli ? 'hidden data-connexion-cachee' : '';
    $avecGoogle = \App\Http\Controllers\Auth\GoogleAuthController::disponible();
    $avecApple = \App\Http\Controllers\Auth\AppleAuthController::disponible();
    $avecFacebook = \App\Http\Controllers\Auth\FacebookAuthController::disponible();
@endphp
@if($avecApple)
    <a href="{{ route('auth.apple') }}" data-turbo="false" data-connexion="apple" {!! $cache !!}
       class="mt-6 flex min-h-11 w-full items-center justify-center gap-3 rounded-xl bg-black px-5 py-3 font-semibold text-white transition hover:bg-gray-800 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2">
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M16.37 12.6c-.03-2.6 2.12-3.85 2.22-3.91-1.21-1.77-3.09-2.01-3.76-2.04-1.6-.16-3.12.94-3.93.94-.81 0-2.06-.92-3.39-.89-1.74.03-3.35 1.01-4.25 2.57-1.81 3.14-.46 7.79 1.3 10.34.86 1.25 1.89 2.65 3.24 2.6 1.3-.05 1.79-.84 3.36-.84 1.57 0 2.01.84 3.38.81 1.4-.02 2.28-1.27 3.13-2.53.99-1.45 1.39-2.85 1.42-2.92-.03-.01-2.72-1.04-2.75-4.13zM13.79 4.96c.71-.87 1.2-2.07 1.06-3.27-1.03.04-2.28.69-3.02 1.55-.66.76-1.24 1.99-1.09 3.16 1.15.09 2.33-.58 3.05-1.44z"/>
        </svg>
        Continuer avec Apple
    </a>
@endif
@if($avecGoogle)
    <a href="{{ route('auth.google') }}" data-turbo="false" data-connexion="google" {!! $cache !!}
       class="{{ $avecApple ? 'mt-3' : 'mt-6' }} flex min-h-11 w-full items-center justify-center gap-3 rounded-xl border border-gray-200 bg-white px-5 py-3 font-semibold text-gray-700 transition hover:border-gray-300 hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2">
        <svg class="h-5 w-5" viewBox="0 0 48 48" aria-hidden="true">
            <path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/>
            <path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>
            <path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/>
            <path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/>
        </svg>
        Continuer avec Google
    </a>
@endif
@if($avecFacebook)
    <a href="{{ route('auth.facebook') }}" data-turbo="false" data-connexion="facebook" {!! $cache !!}
       class="{{ ($avecApple || $avecGoogle) ? 'mt-3' : 'mt-6' }} flex min-h-11 w-full items-center justify-center gap-3 rounded-xl bg-[#1877F2] px-5 py-3 font-semibold text-white transition hover:bg-[#166FE5] focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2">
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
            <path d="M24 12.07C24 5.41 18.63 0 12 0S0 5.4 0 12.07C0 18.1 4.39 23.1 10.13 24v-8.44H7.08v-3.49h3.04V9.41c0-3.02 1.8-4.7 4.54-4.7 1.31 0 2.68.24 2.68.24v2.97h-1.5c-1.5 0-1.96.93-1.96 1.89v2.26h3.32l-.53 3.5h-2.8V24C19.62 23.1 24 18.1 24 12.07z"/>
        </svg>
        Continuer avec Facebook
    </a>
@endif
@if($avecGoogle || $avecApple || $avecFacebook)
    <div {!! $cache !!} class="mt-6 flex items-center gap-3 text-xs text-gray-400">
        <span class="h-px flex-1 bg-gray-200"></span>ou avec ton e-mail<span class="h-px flex-1 bg-gray-200"></span>
    </div>
@endif
@if($appli && ($avecGoogle || $avecApple || $avecFacebook))
    <p data-connexion-erreur hidden class="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700"></p>
    <script src="{{ asset('js/connexion-appli.js') }}?v={{ @filemtime(public_path('js/connexion-appli.js')) }}"
            data-natif="{{ route('auth.apple.natif') }}" data-retour="{{ route('auth.appli.retour') }}"></script>
@endif
