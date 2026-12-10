<!doctype html>
<html lang="fr">
<head>@include('pdf.affiches._tete')
<style>
    .carte { position: absolute; left: 10mm; width: 112mm; padding: 5mm 7mm; background: #fff; border-radius: 4mm; color: #0b3f3a; }
    .carte .t { font-weight: bold; font-size: 13.5pt; line-height: 1.2; color: #0c5a53; }
    .carte .d { font-size: 10pt; line-height: 1.4; margin-top: 1.5mm; color: #334155; }
    .num { position: absolute; left: -3mm; top: -3mm; width: 9mm; height: 9mm; border-radius: 4.5mm; text-align: center; font-weight: bold; font-size: 12pt; line-height: 9mm; }
</style>
</head>
<body>
    <img class="abs" src="{{ $f('images/affiches/logo-blanc.png') }}" alt="Swap’Îles" style="left: 39mm; top: 9mm; width: 70mm;">
    <div class="abs c b" style="left: 0; width: 148mm; top: 36mm; font-size: 36pt; line-height: 1.1;">Point Relais</div>
    <div class="abs c clair" style="left: 10mm; width: 128mm; top: 54mm; font-size: 11pt;">{{ \Illuminate\Support\Str::limit($nom, 45) }}</div>

    <div class="carte" style="top: 68mm;">
        <div class="num pill">1</div>
        <div class="t">Vous venez chercher un colis ?</div>
        <div class="d">Donnez-nous votre <b>code de retrait</b>. Il est dans l’appli Swap’Îles, sur la page de votre commande.</div>
    </div>
    <div class="carte" style="top: 108mm;">
        <div class="num pill">2</div>
        <div class="t">Vous déposez un colis ?</div>
        <div class="d">Colis fermé et bien emballé, {{ $poids }} kg maximum. Nous le gardons {{ $garde }} jours pour l’acheteur.</div>
    </div>

    <div class="abs" style="left: 14mm; top: 152mm; width: 40mm; height: 40mm; background: #fff; border-radius: 3mm;"></div>
    <img class="abs" src="{{ $qr }}" alt="QR code vers l’appli Swap’Îles" style="left: 16.5mm; top: 154.5mm; width: 35mm; height: 35mm;">
    <div class="abs c pill b" style="left: 62mm; top: 158mm; width: 72mm; padding: 2.5mm 0; border-radius: 6mm; font-size: 12pt; line-height: 1.15;">Pas encore sur<br>Swap’Îles ?</div>
    <div class="abs c" style="left: 62mm; top: 176mm; width: 72mm; font-size: 9.5pt; line-height: 1.35;">Scannez et téléchargez<br><b>l’appli gratuite</b></div>

    <div class="abs pill" style="left: 0; top: 204mm; width: 148mm; height: 6mm;"></div>
</body>
</html>
