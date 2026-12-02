{{--
    Action principale de la fiche : UNE seule, la plus directe pour obtenir
    l'article (loi de Hick). Rendue deux fois : dans l'encadré d'achat et dans
    la barre collante du bas (mobile). La barre ne duplique aucune logique :
    elle pointe vers la même route, ou soumet le même formulaire (attribut form=).

    Paramètres :
      - $action      : 'acheter' | 'don' | 'especes' | 'echange' | 'interet' | 'message' | 'connexion'
      - $listing, $offreSpeciale (facultatif)
      - $actionVisee : (visiteur) l'action à laquelle mène la connexion
      - $classes     : classes du bouton / lien
      - $dansBarre   : true dans la barre du bas (libellés courts, form= au lieu du formulaire)
--}}
@php
    $dansBarre = $dansBarre ?? false;
    $offreSpeciale = $offreSpeciale ?? null;
@endphp
@switch($action)
    @case('acheter')
        @if($offreSpeciale)
            <a href="{{ route('checkout.show', ['listing' => $listing, 'offer' => $offreSpeciale->id]) }}" data-cta-principal class="{{ $classes }}">
                {{ $dansBarre ? 'Acheter à ' . $offreSpeciale->amount . ' €' : '💳 Acheter à ' . $offreSpeciale->amount . ' €' }}
            </a>
        @else
            <a href="{{ route('checkout.show', $listing) }}" data-cta-principal class="{{ $classes }}">
                {{ $dansBarre ? 'Acheter' : '💳 Acheter par CB sécurisé' }}
            </a>
        @endif
        @break

    @case('don')
        @if($dansBarre)
            <button type="submit" form="form-demande-don" data-cta-principal class="{{ $classes }}">🎁 Demander ce don</button>
        @else
            <form method="POST" action="{{ route('listings.request-mode', ['listing' => $listing, 'mode' => 'don']) }}" id="form-demande-don">
                @csrf
                <button data-cta-principal class="{{ $classes }}">🎁 Demander ce don</button>
            </form>
        @endif
        @break

    @case('especes')
        @if($dansBarre)
            <button type="submit" form="form-especes" data-cta-principal class="{{ $classes }}">💵 Payer en espèces</button>
        @else
            <form method="POST" action="{{ route('listings.request-mode', ['listing' => $listing, 'mode' => 'cash']) }}" id="form-especes">
                @csrf
                <button data-cta-principal class="{{ $classes }}">💵 Payer en espèces</button>
            </form>
        @endif
        @break

    @case('echange')
        <a href="{{ route('exchange.create', $listing) }}" data-cta-principal class="{{ $classes }}">🔄 Proposer un échange</a>
        @break

    @case('interet')
        {{-- Seulement dans la barre : le formulaire est dans l'encadré « autre île ». --}}
        <button type="submit" form="form-interet-livraison" data-cta-principal class="{{ $classes }}">📩 Demander la livraison</button>
        @break

    @case('connexion')
        <a href="{{ route('login') }}" data-cta-principal class="{{ $classes }}">
            @if($dansBarre)
                {{-- Visiteur : même libellé que pour un membre, la connexion vient ensuite. --}}
                @php
                    $libelleVisiteur = match ($actionVisee ?? null) {
                        'don' => '🎁 Demander ce don',
                        'echange' => '🔄 Proposer un échange',
                        'message' => '💬 Contacter',
                        default => 'Acheter',
                    };
                @endphp
                {{ $libelleVisiteur }}
            @else
                Se connecter pour acheter
            @endif
        </a>
        @break

    @default
        <a href="{{ route('account.messages.start', $listing) }}" data-cta-principal class="{{ $classes }}">💬 Envoyer un message</a>
@endswitch
