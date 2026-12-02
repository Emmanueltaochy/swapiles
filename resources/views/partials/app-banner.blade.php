{{--
    Bandeau « Télécharger l'appli » — téléphones seulement, sur le site.

    Caché au départ ; public/js/app-banner.js l'affiche si :
      - on est sur un iPhone / iPad / Android (pas sur ordinateur) ;
      - on n'est PAS dans l'application elle-même ;
      - la personne ne l'a pas fermé ces 30 derniers jours.
    Un membre connecté qui utilise déjà l'appli ne le reçoit même pas.
    Le bouton mène à l'App Store sur iPhone, à Google Play sur Android.
--}}
@unless(auth()->check() && auth()->user()->utiliseLAppli())
    <div data-bandeau-appli hidden
         data-lien-ios="{{ \App\Support\LiensStores::ios() }}"
         data-lien-android="{{ \App\Support\LiensStores::android() }}"
         class="border-b border-teal-100 bg-white">
        <div class="mx-auto flex max-w-7xl items-center gap-2 py-1.5 pl-1 pr-4">
            <button type="button" data-bandeau-fermer aria-label="Fermer"
                    class="grid h-11 w-11 shrink-0 place-items-center rounded-full text-lg text-gray-400 hover:bg-gray-100 hover:text-gray-600">×</button>
            <img src="{{ asset('images/app-icon.png') }}" alt="" width="44" height="44" class="h-11 w-11 shrink-0 rounded-xl shadow-sm">
            <div class="min-w-0 flex-1 leading-tight">
                <p class="truncate text-sm font-bold text-gray-900">Swap'Îles</p>
                <p class="truncate text-xs text-gray-500">Appli gratuite, plus rapide</p>
            </div>
            <a href="#" data-bandeau-lien rel="noopener"
               class="inline-flex min-h-11 shrink-0 items-center rounded-full bg-teal-600 px-4 text-sm font-bold text-white hover:bg-teal-700">Installer</a>
        </div>
    </div>
@endunless
