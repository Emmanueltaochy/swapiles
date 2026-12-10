@php
    $carte = 'border-radius:.9rem;padding:.85rem 1rem;background:rgba(148,163,184,.10);';
    $titre = 'font-size:.72rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase;opacity:.6;margin-bottom:.4rem;';
    $lien = 'color:rgb(13,148,136);font-weight:700;text-decoration:underline;';
    $verdicts = \App\Support\VerificationRelais::VERDICTS;
    $fond = ['conforme' => 'rgba(16,185,129,.15)', 'a_regarder' => 'rgba(245,158,11,.18)', 'non_conforme' => 'rgba(239,68,68,.16)'];
@endphp

<div style="display:flex;flex-direction:column;gap:.9rem;">

    {{-- Verdict des vérifications automatiques --}}
    <div style="{{ $carte }} background:{{ $fond[$c->verdict] ?? 'rgba(148,163,184,.12)' }};">
        <div style="{{ $titre }}">Vérifications automatiques</div>
        <div style="font-size:1.05rem;font-weight:800;margin-bottom:.5rem;">
            {{ $verdicts[$c->verdict] ?? '⏳ Vérification en cours… (rouvre dans une minute)' }}
        </div>
        @foreach($c->verifications ?? [] as $r)
            <div style="display:flex;gap:.5rem;align-items:flex-start;padding:.3rem 0;border-top:1px solid rgba(148,163,184,.25);">
                <span style="font-size:1.05rem;line-height:1.3;">{{ $r['ok'] === true ? '✅' : ($r['ok'] === false ? '❌' : '⚠️') }}</span>
                <div>
                    <div style="font-weight:700;">{{ $r['titre'] }}</div>
                    <div style="font-size:.88rem;opacity:.85;">{{ $r['detail'] }}</div>
                </div>
            </div>
        @endforeach
        @if($c->verifie_at)
            <div style="font-size:.72rem;opacity:.55;margin-top:.4rem;">Vérifié le {{ $c->verifie_at->format('d/m/Y à H:i') }}</div>
        @endif
    </div>

    {{-- Photos --}}
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.7rem;">
        @foreach(['photo_devanture' => 'Devanture', 'photo_stockage' => 'Coin stockage'] as $champ => $nom)
            <div style="{{ $carte }}">
                <div style="{{ $titre }}">{{ $nom }}</div>
                @if($url = $c->photoUrl($champ))
                    <a href="{{ $url }}" target="_blank" rel="noopener">
                        <img src="{{ $url }}" alt="{{ $nom }}" style="width:100%;height:190px;object-fit:cover;border-radius:.6rem;">
                    </a>
                @else
                    <div style="opacity:.6;font-size:.9rem;">Pas de photo.</div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- Le commerce --}}
    <div style="{{ $carte }}">
        <div style="{{ $titre }}">Le commerce</div>
        <div style="font-weight:800;font-size:1.05rem;">{{ $c->commerce }}</div>
        <div style="font-size:.9rem;opacity:.85;">{{ \App\Models\CandidatureRelais::TYPES_COMMERCE[$c->type_commerce] ?? '' }}{{ $c->raison_sociale ? ' · ' . $c->raison_sociale : '' }}</div>
        <div style="margin-top:.4rem;">📍 {{ $c->adresseComplete() }} ({{ $c->territoire }})
            @if($c->latitude && $c->longitude)
                · <a style="{{ $lien }}" target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $c->latitude }},{{ $c->longitude }}">voir sur la carte</a>
            @endif
        </div>
        @if($c->siret)
            <div style="margin-top:.25rem;">🧾 SIRET {{ substr($c->siret, 0, 3) }} {{ substr($c->siret, 3, 3) }} {{ substr($c->siret, 6, 3) }} {{ substr($c->siret, 9) }}
                · <a style="{{ $lien }}" target="_blank" rel="noopener" href="https://annuaire-entreprises.data.gouv.fr/etablissement/{{ $c->siret }}">fiche officielle</a>
            </div>
        @endif
        <div style="margin-top:.25rem;">📦 Place pour {{ (int) $c->capacite_colis }} colis</div>
    </div>

    {{-- Horaires --}}
    <div style="{{ $carte }}">
        <div style="{{ $titre }}">Horaires</div>
        <table style="width:100%;font-size:.9rem;border-collapse:collapse;">
            @foreach(\App\Models\CandidatureRelais::JOURS as $cle => $jour)
                @php $plages = $c->horaires_semaine[$cle] ?? []; @endphp
                <tr>
                    <td style="padding:.15rem 0;font-weight:700;width:7rem;">{{ $jour }}</td>
                    <td style="padding:.15rem 0;{{ $plages ? '' : 'opacity:.5;' }}">{{ $plages ? collect($plages)->map(fn ($p) => $p[0] . ' – ' . $p[1])->implode('   ·   ') : 'Fermé' }}</td>
                </tr>
            @endforeach
        </table>
        @if(! $c->horaires_semaine && $c->horaires)
            <div>{{ $c->horaires }}</div>
        @endif
    </div>

    {{-- Contact --}}
    <div style="{{ $carte }}">
        <div style="{{ $titre }}">Contact</div>
        <div style="font-weight:700;">{{ $c->contact }}</div>
        <div>📞 <a style="{{ $lien }}" href="tel:{{ preg_replace('/[^0-9+]/', '', (string) $c->telephone) }}">{{ $c->telephone }}</a></div>
        <div>✉️ <a style="{{ $lien }}" href="mailto:{{ $c->email }}">{{ $c->email }}</a> {{ $c->user_id ? '· a un compte Swap’Îles' : '' }}</div>
        @if($c->message)
            <div style="margin-top:.4rem;white-space:pre-wrap;font-size:.9rem;">💬 {{ $c->message }}</div>
        @endif
    </div>

    @if($c->notes)
        <div style="{{ $carte }}">
            <div style="{{ $titre }}">Historique</div>
            <div style="white-space:pre-wrap;font-size:.85rem;opacity:.85;">{{ $c->notes }}</div>
        </div>
    @endif
</div>
