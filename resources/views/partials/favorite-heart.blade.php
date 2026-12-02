{{--
    Cœur « favori » d'une carte d'annonce.

    Un seul composant pour toutes les pages : accueil, recherche, favoris.
    Le clic ne recharge pas la page (voir public/js/favorite.js) et l'état
    de départ vient d'une liste chargée une seule fois par page, pas d'une
    requête par vignette.

    Zone de toucher 44 × 44 px (le bouton) ; la pastille blanche visible
    reste à ~36 px (pseudo-élément ::before), sans toucher au contenu du
    bouton que resources/js/optimiste.js remplace (❤️ / 🤍).

    Paramètre : $listing
--}}
@auth
    @php $dejaFavori = auth()->user()->aEnFavori($listing->id); @endphp
    <button type="button"
            data-favori-url="{{ route('account.favorites.toggle', $listing) }}"
            data-favori="{{ $dejaFavori ? '1' : '0' }}"
            aria-pressed="{{ $dejaFavori ? 'true' : 'false' }}"
            aria-label="{{ $dejaFavori ? 'Retirer des favoris' : 'Ajouter aux favoris' }}"
            class="absolute right-1 top-1 z-20 grid h-11 w-11 place-items-center rounded-full text-lg transition before:absolute before:inset-1 before:-z-10 before:rounded-full before:bg-white/90 before:shadow before:content-['']">
        {{ $dejaFavori ? '❤️' : '🤍' }}
    </button>
@else
    {{-- Un BOUTON, jamais un lien : ce cœur est placé dans le lien de la
         carte, et un lien dans un lien est interdit en HTML. Le navigateur
         coupait alors la carte en deux — la photo dans une case de la grille,
         le texte dans la suivante — pour tous les visiteurs non connectés.
         L'envoi vers la connexion est fait par public/js/favorite.js. --}}
    <button type="button"
            data-favori-connexion="{{ route('login') }}"
            aria-label="Se connecter pour ajouter aux favoris"
            class="absolute right-1 top-1 z-20 grid h-11 w-11 place-items-center rounded-full text-lg text-gray-500 transition before:absolute before:inset-1 before:-z-10 before:rounded-full before:bg-white/90 before:shadow before:content-['']">♡</button>
@endauth
