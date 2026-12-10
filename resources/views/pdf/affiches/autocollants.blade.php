<!doctype html>
<html lang="fr">
<head>@include('pdf.affiches._tete')
<style>
    body { background: #fff; }
    .rond { position: absolute; width: 90mm; height: 90mm; border-radius: 45mm; background: #0c5a53; border: 2.5mm solid #c4f135; }
    .coupe { position: absolute; width: 96mm; height: 96mm; border-radius: 48mm; border: 0.3mm dashed #cbd5e1; }
</style>
</head>
<body>
    <div class="abs c" style="left: 0; width: 210mm; top: 10mm; font-size: 9pt; color: #64748b;">À imprimer sur papier autocollant (ou à scotcher), puis découper en suivant les pointillés. · {{ $nom }}</div>
    @foreach([[12, 40], [108, 40], [12, 158], [108, 158]] as [$x, $y])
        <div class="coupe" style="left: {{ $x - 3 }}mm; top: {{ $y - 3 }}mm;"></div>
        <div class="rond" style="left: {{ $x - 2.5 }}mm; top: {{ $y - 2.5 }}mm;"></div>
        <img class="abs" src="{{ $f('images/affiches/logo-blanc.png') }}" alt="Swap’Îles" style="left: {{ $x + 15 }}mm; top: {{ $y + 13 }}mm; width: 60mm;">
        <div class="abs c b" style="left: {{ $x }}mm; width: 90mm; top: {{ $y + 38 }}mm; font-size: 28pt; line-height: 1;">Point</div>
        <div class="abs c b" style="left: {{ $x }}mm; width: 90mm; top: {{ $y + 50 }}mm; font-size: 28pt; line-height: 1;">Relais</div>
        <div class="abs c pill b" style="left: {{ $x + 17 }}mm; width: 56mm; top: {{ $y + 65 }}mm; padding: 1.5mm 0; border-radius: 4mm; font-size: 8.5pt;">Colis déposés et retirés ici</div>
    @endforeach
</body>
</html>
