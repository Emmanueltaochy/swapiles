@php
    // Positions issues du fond (resources/affiches/vitrine.html), en mm sur A4 ; l'A3 les agrandit.
    $m = fn ($v) => round($v * $s, 2) . 'mm';
    $p = fn ($v) => round($v * $s, 1) . 'pt';
    $nomCourt = \Illuminate\Support\Str::limit($nom, 38);
    $horairesCourts = \Illuminate\Support\Str::limit($horaires, 80);
@endphp
<!doctype html>
<html lang="fr">
<head>@include('pdf.affiches._tete')
<style>
    .fond { position: absolute; left: 0; top: 0; width: {{ $m(210) }}; height: {{ $m(297) }}; }
    .commerce { position: absolute; left: {{ $m(24) }}; width: {{ $m(162) }}; text-align: center; color: #fff; }
</style>
</head>
<body>
    <img class="fond" src="{{ $f('images/affiches/vitrine-fond.jpg') }}" alt="">

    @if($horairesCourts)
        <div class="commerce" style="top: {{ $m(224.6) }}; font-weight: bold; font-size: {{ $p(13) }}; line-height: 1.2;">{{ $nomCourt }}</div>
        <div class="commerce" style="top: {{ $m(231.4) }}; font-size: {{ $p(8.5) }}; line-height: 1.2; color: #ccfbf1;">{{ $horairesCourts }}</div>
    @else
        <div class="commerce" style="top: {{ $m(226.8) }}; font-weight: bold; font-size: {{ $p(14) }}; line-height: 1.2;">{{ $nomCourt }}</div>
    @endif

    <img src="{{ $qr }}" alt="QR code vers l’appli Swap’Îles"
         style="position: absolute; left: {{ $m(48.5) }}; top: {{ $m(247.5) }}; width: {{ $m(31) }}; height: {{ $m(31) }};">
</body>
</html>
