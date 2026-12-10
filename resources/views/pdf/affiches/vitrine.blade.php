@php
    $m = fn ($v) => round($v * $s, 2) . 'mm';
    $p = fn ($v) => round($v * $s, 1) . 'pt';
@endphp
<!doctype html>
<html lang="fr">
<head>@include('pdf.affiches._tete')</head>
<body>
    {{-- Logo --}}
    <div class="c" style="padding: {{ $m(12) }} 0 {{ $m(8) }};">
        <img src="{{ $logo }}" alt="Swap’Îles" style="width: {{ $m(78) }};">
    </div>

    {{-- Bandeau --}}
    <div class="teal c" style="padding: {{ $m(11) }} {{ $m(10) }} {{ $m(12) }};">
        <div class="b" style="font-size: {{ $p(58) }}; letter-spacing: {{ $m(1.2) }}; line-height: 1.05;">POINT RELAIS</div>
        <div class="clair" style="font-size: {{ $p(17) }}; margin-top: {{ $m(4) }};">Vos colis Swap’Îles se déposent et se retirent ici</div>
    </div>

    {{-- Vendu / acheté --}}
    <table style="width: 100%; margin-top: {{ $m(10) }};">
        <tr>
            <td style="width: 50%; padding: 0 {{ $m(5) }} 0 {{ $m(14) }};">
                <div style="border: {{ $m(0.8) }} solid #99f6e4; border-radius: {{ $m(4) }}; padding: {{ $m(6) }} {{ $m(6) }}; height: {{ $m(38) }};">
                    <div class="b" style="font-size: {{ $p(17) }}; color: #0f766e;">Vous avez vendu ?</div>
                    <div style="font-size: {{ $p(13) }}; margin-top: {{ $m(3) }}; line-height: 1.35;">Déposez votre colis emballé à la caisse.</div>
                </div>
            </td>
            <td style="width: 50%; padding: 0 {{ $m(14) }} 0 {{ $m(5) }};">
                <div style="border: {{ $m(0.8) }} solid #99f6e4; border-radius: {{ $m(4) }}; padding: {{ $m(6) }} {{ $m(6) }}; height: {{ $m(38) }};">
                    <div class="b" style="font-size: {{ $p(17) }}; color: #0f766e;">Vous avez acheté ?</div>
                    <div style="font-size: {{ $p(13) }}; margin-top: {{ $m(3) }}; line-height: 1.35;">Retirez-le ici avec votre code de retrait.</div>
                </div>
            </td>
        </tr>
    </table>

    {{-- Le commerce --}}
    <div class="c" style="margin: {{ $m(9) }} {{ $m(14) }} 0; padding: {{ $m(6) }} {{ $m(6) }}; background: #f0fdfa; border-radius: {{ $m(4) }};">
        <div class="b" style="font-size: {{ $p(20) }};">{{ $nom }}</div>
        @if($adresse)<div class="gris" style="font-size: {{ $p(11) }}; margin-top: {{ $m(1.5) }};">{{ $adresse }}</div>@endif
        @if($horaires)<div style="font-size: {{ $p(11) }}; margin-top: {{ $m(2.5) }};"><span class="b">Horaires :</span> {{ $horaires }}</div>@endif
    </div>

    {{-- QR code --}}
    <table style="width: 100%; margin-top: {{ $m(10) }};">
        <tr>
            <td style="width: {{ $m(66) }}; padding-left: {{ $m(14) }};">
                <img src="{{ $qr }}" alt="QR code vers l’appli Swap’Îles" style="width: {{ $m(48) }}; height: {{ $m(48) }};">
            </td>
            <td style="padding: {{ $m(5) }} {{ $m(14) }} 0 0;">
                <div class="b" style="font-size: {{ $p(18) }}; line-height: 1.25;">Achetez et vendez d’occasion près de chez vous</div>
                <div class="gris" style="font-size: {{ $p(12) }}; margin-top: {{ $m(3) }}; line-height: 1.4;">Scannez pour télécharger l’appli gratuite Swap’Îles.<br>Annonce gratuite, 0 % de commission pour le vendeur.</div>
                <div class="b" style="font-size: {{ $p(14) }}; margin-top: {{ $m(3) }}; color: #0f766e;">swapiles.com</div>
            </td>
        </tr>
    </table>
</body>
</html>
