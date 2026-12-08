@extends('layouts.app')

@section('title', 'Inscription — Swap\'Îles')

@section('content')
<section class="flex min-h-[80vh] items-center justify-center bg-gray-50 px-4 py-12">
    <div class="w-full max-w-md">

        <div class="mb-6 text-center">
            <a href="{{ url('/') }}" class="inline-flex items-center gap-1.5 text-xl font-bold text-gray-900">
                <span aria-hidden="true">🌴</span> Swap'Îles
            </a>
        </div>

        <div class="rounded-2xl border border-gray-100 bg-white p-6 shadow-sm sm:p-8">
            <h1 class="text-2xl font-bold text-gray-900">Créer un compte</h1>
            <p class="mt-1 text-gray-500">La marketplace seconde main des îles.</p>

            <div class="mt-4 flex flex-wrap gap-2 text-xs font-medium">
                <span class="rounded-full bg-teal-50 px-2.5 py-1 text-teal-700">✅ Gratuit</span>
                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-700">⚡ Vends en 2 minutes</span>
                <span class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-600">🛡️ Paiement sécurisé</span>
            </div>

            @if($errors->any())
                <div class="mt-5 rounded-xl bg-red-50 p-4 text-sm text-red-700">
                    {{ $errors->first() }}
                </div>
            @endif

            @if($parrainInvitant ?? null)
                <div class="mt-5 rounded-xl border border-teal-100 bg-teal-50 p-4 text-sm text-teal-900">
                    🎁 <strong>{{ $parrainInvitant }}</strong> t’invite sur Swap’Îles : tes frais de protection seront <strong>offerts</strong> sur ton 1er achat !
                </div>
            @endif

            @if($google ?? null)
                <div class="mt-5 rounded-xl border border-teal-100 bg-teal-50 p-4 text-sm text-teal-900">
                    Compte {{ \App\Support\ConnexionSociale::NOMS[$google['fournisseur'] ?? 'google'] ?? 'Google' }} <strong>{{ $google['email'] }}</strong> : choisis ton île pour terminer.
                    <a href="{{ route('register', ['sans_google' => 1]) }}" class="mt-1 block font-semibold text-teal-700 underline">Utiliser plutôt un e-mail et un mot de passe</a>
                </div>
            @else
                @include('auth.partials.connexion-sociale')
            @endif

            <form method="POST" action="{{ route('register.store') }}" class="mt-6 space-y-4">
                @csrf
                <input type="hidden" name="device_fingerprint" value="">
                @include('partials.device-fingerprint')

                <div>
                    <label for="name" class="mb-1 block text-sm font-semibold text-gray-700">Nom</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $google['name'] ?? '') }}" required autofocus autocomplete="name"
                           class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-100 @error('name') border-red-300 @enderror">
                    @error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                @unless($google ?? null)
                <div>
                    <label for="email" class="mb-1 block text-sm font-semibold text-gray-700">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email"
                           class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-100 @error('email') border-red-300 @enderror">
                    @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                @endunless

                @php
                    $territoiresInscription = [
                        'La Réunion' => '🇷🇪 La Réunion',
                        'Guadeloupe' => '🇬🇵 La Guadeloupe',
                        'Martinique' => '🇲🇶 La Martinique',
                        'Guyane' => '🇬🇫 La Guyane',
                        'Mayotte' => '🇾🇹 Mayotte',
                    ];
                    $territoireOld = old('territoire', $territoirePreselect ?? 'La Réunion');
                @endphp
                <div>
                    <label for="territoire" class="mb-1 block text-sm font-semibold text-gray-700">Votre île</label>
                    <select id="territoire" name="territoire" required
                            class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-100 @error('territoire') border-red-300 @enderror">
                        @foreach($territoiresInscription as $value => $labelAffiche)
                            <option value="{{ $value }}" @selected($territoireOld === $value)>{{ $labelAffiche }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-400">On vous montrera en priorité les annonces de votre île.</p>
                    @error('territoire')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                @unless($google ?? null)
                <div>
                    <label for="password" class="mb-1 block text-sm font-semibold text-gray-700">Mot de passe</label>
                    <input id="password" type="password" name="password" required autocomplete="new-password"
                           class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-100 @error('password') border-red-300 @enderror">
                    @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="password_confirmation" class="mb-1 block text-sm font-semibold text-gray-700">Confirmer le mot de passe</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"
                           class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                </div>
                @endunless

                @php
                    $commentConnuOptions = [
                        'Réseaux sociaux (Instagram, TikTok, Facebook…)',
                        'Recherche Google',
                        'Bouche à oreille (ami, famille)',
                        'Publicité en ligne',
                        'Affiche / flyer / événement local',
                        'Presse / radio',
                        'Autre',
                    ];
                @endphp
                @php
                    $reseauxOptions = ['Instagram', 'TikTok', 'Facebook', 'Snapchat', 'YouTube', 'X (Twitter)', 'LinkedIn', 'Autre réseau'];
                    $oldReseaux = (array) old('reseaux', []);
                    $isReseaux = \Illuminate\Support\Str::startsWith((string) old('comment_connu'), 'Réseaux sociaux');
                @endphp
                <div>
                    <label for="comment_connu" class="mb-1 block text-sm font-semibold text-gray-700">Comment nous avez-vous connu ?</label>
                    <select id="comment_connu" name="comment_connu"
                            onchange="swpToggleConnu(this.value)"
                            class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                        <option value="">— Choisir (facultatif) —</option>
                        @foreach($commentConnuOptions as $opt)
                            <option value="{{ $opt }}" @selected(old('comment_connu') === $opt)>{{ $opt }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Quel(s) réseau(x) social(aux) : affiché si « Réseaux sociaux » est choisi --}}
                <div id="comment_connu_reseaux_wrap" style="display: {{ $isReseaux ? 'block' : 'none' }};">
                    <p class="mb-2 text-sm font-semibold text-gray-700">Sur quel(s) réseau(x) ? <span class="font-normal text-gray-400">(plusieurs choix possibles)</span></p>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach($reseauxOptions as $rs)
                            <label class="flex items-center gap-2 rounded-xl border border-gray-200 px-3 py-2 text-sm text-gray-700 cursor-pointer hover:border-teal-400">
                                <input type="checkbox" name="reseaux[]" value="{{ $rs }}" @checked(in_array($rs, $oldReseaux, true))
                                       class="rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                                {{ $rs }}
                            </label>
                        @endforeach
                    </div>
                </div>

                <div id="comment_connu_autre_wrap" style="display: {{ old('comment_connu') === 'Autre' ? 'block' : 'none' }};">
                    <label for="comment_connu_autre" class="mb-1 block text-sm font-semibold text-gray-700">Précisez</label>
                    <input id="comment_connu_autre" type="text" name="comment_connu_autre" value="{{ old('comment_connu_autre') }}" maxlength="255"
                           placeholder="Dites-nous comment"
                           class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                </div>

                <script>
                    function swpToggleConnu(value) {
                        var isReseaux = value.indexOf('Réseaux sociaux') === 0;
                        document.getElementById('comment_connu_reseaux_wrap').style.display = isReseaux ? 'block' : 'none';
                        document.getElementById('comment_connu_autre_wrap').style.display = (value === 'Autre') ? 'block' : 'none';
                    }
                </script>

                @if($parrainageVisible ?? false)
                    <div>
                        <label for="code_parrainage" class="mb-1 block text-sm font-semibold text-gray-700">Code de parrainage <span class="font-normal text-gray-400">(facultatif)</span></label>
                        <input id="code_parrainage" type="text" name="code_parrainage" value="{{ old('code_parrainage', $codeParrainage ?? '') }}" maxlength="20" autocomplete="off" autocapitalize="characters"
                               placeholder="Ex : LEA974"
                               class="w-full rounded-xl border border-gray-200 bg-white px-4 py-3 uppercase outline-none transition focus:border-teal-500 focus:ring-2 focus:ring-teal-100 @error('code_parrainage') border-red-300 @enderror">
                        @error('code_parrainage')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-gray-500">Un ami t’a invité ? Avec son code, ta protection acheteur est offerte sur ton 1er achat.</p>
                    </div>
                @endif

                <button class="w-full rounded-xl bg-teal-600 px-5 py-3 font-semibold text-white transition hover:bg-teal-700 focus-visible:ring-2 focus-visible:ring-teal-500 focus-visible:ring-offset-2">
                    Créer mon compte
                </button>
            </form>
        </div>

        <p class="mt-6 text-center text-sm text-gray-500">
            Déjà inscrit ?
            <a href="{{ route('login') }}" class="font-semibold text-teal-700 hover:text-teal-900">Se connecter</a>
        </p>
    </div>
</section>
@endsection
