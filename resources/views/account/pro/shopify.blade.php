@extends('layouts.app')

@section('title', 'Shopify — Espace pro Swap’Îles')
@section('robots', 'noindex, nofollow')

@section('content')
@php
    $rapport = $boutique?->dernier_rapport ?? null;
    // Parcours Dev Dashboard (applis personnalisées). Libellés Shopify tels qu'affichés.
    $etapes = [
        ['Sur ordinateur, ouvrez l’administration de votre boutique Shopify : <strong>Paramètres</strong> → <strong>Applications</strong> → <strong>Développer des applications</strong> (<em>Develop apps</em>). Le <strong>Dev Dashboard</strong> s’ouvre. Si Shopify affiche d’abord un bouton <strong>Build apps in Dev Dashboard</strong>, cliquez dessus.'],
        ['Dans <strong>Apps</strong>, cliquez sur <strong>Create app</strong> (en haut à droite), choisissez <strong>Start from Dev Dashboard</strong>, nommez l’app <strong>Swap’Îles</strong> puis cliquez sur <strong>Create</strong>.'],
        ['Sur la page <strong>Versions</strong> de l’app : laissez l’<strong>App URL</strong> proposée par défaut, puis dans <strong>Scopes</strong> ajoutez exactement : <code>read_products</code>, <code>read_inventory</code>, <code>read_locations</code>, <code>read_orders</code>, <code>write_orders</code>.'],
        ['Créez la version puis cliquez sur <strong>Release</strong> pour la publier.'],
        ['Installez l’app sur votre boutique : dans l’app, carte <strong>Installs</strong> → <strong>Install app</strong>, choisissez votre boutique, puis <strong>Install</strong>.'],
        ['Ouvrez <strong>Settings</strong> de l’app : dans la carte <strong>Credentials</strong>, copiez le <strong>Client ID</strong> et le <strong>Client secret</strong> (caché par défaut : cliquez pour l’afficher).'],
        ['Collez ci-dessous l’adresse de votre boutique (<code>ma-boutique.myshopify.com</code>, visible dans Paramètres → Domaines), le Client ID et le Client secret, puis cliquez sur <strong>Connecter</strong>.'],
    ];
@endphp
<div class="mx-auto max-w-3xl space-y-6 px-4 py-8">
    <div>
        <a href="{{ route('account.pro.ventes') }}" class="-ml-2 inline-flex min-h-11 items-center rounded-xl px-2 text-sm font-semibold text-teal-700">‹ Espace professionnel</a>
        <h1 class="text-2xl font-extrabold text-gray-900">🛍️ Shopify</h1>
        <p class="text-sm text-gray-500">Vos produits en stock deviennent des annonces Swap’Îles, et chaque vente ici crée la commande dans Shopify (stock à jour des deux côtés).</p>
    </div>

    @if(session('status'))
        <div class="rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800" role="status">{{ session('status') }}</div>
    @endif

    @if(! \App\Support\ComptePro::livraison($pro))
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            🚚 Les articles Shopify sont vendus <strong>en livraison uniquement</strong>. Votre livraison n’est pas encore activée : demandez-la à l’équipe Swap’Îles avant d’importer.
        </div>
    @endif

    @if($boutique)
        {{-- Boutique connectée --}}
        <section class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm">
            <div class="flex items-start gap-3">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-emerald-50 text-xl" aria-hidden="true">✅</span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-extrabold text-gray-900">{{ $boutique->nom_boutique ?? $boutique->domaine }}</h2>
                    <p class="truncate text-sm text-gray-500">{{ $boutique->domaine }}</p>
                    <p class="mt-1 text-sm text-gray-600">App Swap’Îles •••• connectée le {{ $boutique->connectee_at?->format('d/m/Y à H:i') }}</p>
                </div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-3">
                <div class="rounded-2xl bg-gray-50 p-3">
                    <p class="text-xs font-semibold text-gray-500">Annonces en ligne</p>
                    <p class="text-xl font-extrabold text-gray-900">{{ $annoncesEnLigne }}</p>
                </div>
                <div class="rounded-2xl bg-gray-50 p-3">
                    <p class="text-xs font-semibold text-gray-500">Dernière synchro</p>
                    <p class="text-base font-extrabold text-gray-900">{{ $boutique->derniere_synchro_at ? $boutique->derniere_synchro_at->locale('fr')->diffForHumans() : 'jamais' }}</p>
                </div>
            </div>

            @if($rapport)
                <p class="mt-3 text-sm text-gray-600">
                    Dernier import : <strong>{{ $rapport['crees'] ?? 0 }}</strong> créée(s) ·
                    <strong>{{ ($rapport['mises_a_jour'] ?? 0) + ($rapport['remises'] ?? 0) }}</strong> mise(s) à jour ·
                    <strong>{{ $rapport['masquees'] ?? 0 }}</strong> masquée(s) (plus de stock)
                </p>
            @endif

            @if($boutique->derniere_erreur)
                <p class="mt-3 rounded-2xl bg-red-50 px-3 py-2 text-sm font-semibold text-red-800">⚠️ {{ \App\Services\ShopifyException::libelle($boutique->derniere_erreur) }}</p>
            @endif

            <form method="POST" action="{{ route('account.pro.shopify.importer') }}" class="mt-4">
                @csrf
                <button type="submit" data-swp-confirme="shopify-importer" class="w-full rounded-2xl bg-teal-600 px-4 py-3 font-bold text-white shadow-sm hover:bg-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2">Importer mes produits</button>
            </form>
            <p class="mt-2 text-xs text-gray-500">Synchronisation automatique toutes les 15 minutes : une annonce par taille / variante en stock, masquée quand le stock tombe à 0, remise en ligne après chaque vente tant qu’il en reste.</p>
        </section>

        @if($ventesEnErreur->isNotEmpty())
            <section class="rounded-3xl border border-red-200 bg-red-50 p-5">
                <h2 class="font-extrabold text-gray-900">Ventes non envoyées à Shopify</h2>
                <p class="text-sm text-red-900">Le stock Shopify n’a pas été décompté pour ces ventes.</p>
                <div class="mt-3 space-y-2">
                    @foreach($ventesEnErreur as $t)
                        <div class="flex items-center gap-3 rounded-2xl bg-white p-3 shadow-sm">
                            <a href="{{ route('account.transactions.show', $t) }}" class="min-w-0 flex-1">
                                <span class="block truncate font-semibold text-gray-900">{{ $t->listing?->title ?? 'Article' }}</span>
                                <span class="text-xs text-gray-500">Vente n°{{ $t->id }} · {{ \App\Services\ShopifyException::libelle($t->shopify_erreur) }}</span>
                            </a>
                            <form method="POST" action="{{ route('account.pro.shopify.renvoyer', $t) }}">
                                @csrf
                                <button type="submit" class="min-h-11 shrink-0 rounded-xl bg-gray-900 px-3 py-2 text-sm font-bold text-white">Renvoyer vers Shopify</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm">
            <h2 class="font-extrabold text-gray-900">Bon à savoir</h2>
            <ul class="mt-2 space-y-1.5 text-sm text-gray-600">
                <li>🧾 Chaque vente crée une commande <strong>payée</strong> dans Shopify (étiquette « Swap’Îles », et « Live » pour les ventes en direct), avec l’adresse de livraison. Shopify n’envoie aucun e-mail au client.</li>
                <li>↩️ Une vente remboursée annule la commande Shopify et remet l’article en stock.</li>
                <li>🏬 Une vente en magasin fait baisser le stock : si un acheteur tente d’acheter le dernier article déjà parti, il est prévenu et l’annonce est masquée.</li>
                <li>✏️ Le prix et le titre suivent Shopify (prix arrondi à l’euro).</li>
            </ul>
        </section>

        <form method="POST" action="{{ route('account.pro.shopify.deconnecter') }}" onsubmit="return confirm('Déconnecter la boutique Shopify ? Vos annonces restent en ligne mais leur stock ne sera plus suivi.')">
            @csrf
            @method('DELETE')
            <button type="submit" class="w-full rounded-2xl border border-gray-200 bg-white px-4 py-3 font-bold text-red-700 hover:bg-red-50">Déconnecter</button>
        </form>
    @else
        <section class="rounded-3xl border border-gray-100 bg-white p-5 shadow-sm">
            <h2 class="font-extrabold text-gray-900">Connecter votre boutique</h2>
            <p class="text-sm text-gray-500">Vous avez déjà le Client ID et le Client secret de l’app ? Collez-les ici. Sinon, suivez le guide juste en dessous.</p>
            <form method="POST" action="{{ route('account.pro.shopify.connecter') }}" class="mt-3 space-y-4">
                @csrf
                <div>
                    <label for="domaine" class="block text-sm font-semibold text-gray-700">Adresse de la boutique</label>
                    <input id="domaine" name="domaine" type="text" inputmode="url" autocomplete="off" autocapitalize="none" spellcheck="false"
                           value="{{ old('domaine') }}" placeholder="ma-boutique.myshopify.com" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 px-3 py-3 text-base focus:border-teal-500 focus:ring-2 focus:ring-teal-500">
                    @error('domaine')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="client_id" class="block text-sm font-semibold text-gray-700">Client ID</label>
                    <input id="client_id" name="client_id" type="text" autocomplete="off" autocapitalize="none" spellcheck="false"
                           value="{{ old('client_id') }}" placeholder="Identifiant client de l’app" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 px-3 py-3 text-base focus:border-teal-500 focus:ring-2 focus:ring-teal-500">
                    @error('client_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="client_secret" class="block text-sm font-semibold text-gray-700">Client secret</label>
                    <input id="client_secret" name="client_secret" type="password" autocomplete="off" placeholder="Secret client de l’app" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 px-3 py-3 text-base focus:border-teal-500 focus:ring-2 focus:ring-teal-500">
                    @error('client_secret')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
                <button type="submit" data-swp-confirme="shopify-connecter" class="min-h-[52px] w-full rounded-2xl bg-teal-600 px-4 py-3 font-bold text-white shadow-sm hover:bg-teal-700 focus:outline-none focus:ring-2 focus:ring-teal-500 focus:ring-offset-2">Connecter</button>
            </form>
        </section>

        {{-- Guide pas à pas, replié : le formulaire (l'action) passe en premier. --}}
        <details class="group rounded-3xl border border-gray-100 bg-white shadow-sm" @if($errors->any()) open @endif>
            <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 p-5 [&::-webkit-details-marker]:hidden">
                <span>
                    <span class="block font-extrabold text-gray-900">Où trouver ces informations ? Le guide en 7 étapes</span>
                    <span class="block text-sm text-gray-500">Environ 5 minutes, depuis un ordinateur de préférence.</span>
                </span>
                <span class="text-xl text-gray-400 group-open:rotate-90" aria-hidden="true">›</span>
            </summary>
            <div class="px-5 pb-5">
            <ol class="space-y-3">
                @foreach($etapes as $i => $etape)
                    <li class="flex gap-3">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-teal-600 text-sm font-bold text-white" aria-hidden="true">{{ $i + 1 }}</span>
                        <p class="text-sm leading-relaxed text-gray-700 [&_code]:rounded [&_code]:bg-gray-100 [&_code]:px-1 [&_code]:text-[13px]">{!! $etape[0] !!}</p>
                    </li>
                @endforeach
            </ol>
            <p class="mt-4 rounded-2xl bg-gray-50 px-3 py-2 text-xs text-gray-600">🔒 Le secret est chiffré chez nous et n’est plus jamais affiché. L’app doit être créée depuis l’administration de <strong>cette</strong> boutique (même organisation Shopify). Vous pouvez couper l’accès à tout moment en désinstallant l’app « Swap’Îles » de votre boutique.</p>
            </div>
        </details>
    @endif
</div>
@endsection
