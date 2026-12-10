<!doctype html>
<html lang="fr">
<head>@include('pdf.affiches._tete')
<style>
    .coupe-v { position: absolute; left: 105mm; top: 0; height: 297mm; border-left: 0.3mm dashed #ffffff; }
    .coupe-h { position: absolute; top: 148.5mm; left: 0; width: 210mm; border-top: 0.3mm dashed #ffffff; }
</style>
</head>
<body>
    @foreach([[0, 0], [105, 0], [0, 148.5], [105, 148.5]] as [$x, $y])
        <img class="abs" src="{{ $f('images/affiches/logo-blanc.png') }}" alt="Swap’Îles" style="left: {{ $x + 25 }}mm; top: {{ $y + 9 }}mm; width: 55mm;">
        <div class="abs c b" style="left: {{ $x + 7 }}mm; width: 91mm; top: {{ $y + 31 }}mm; font-size: 17pt; line-height: 1.15;">Vendez ce qui dort<br>dans vos placards</div>
        <div class="abs c clair" style="left: {{ $x + 9 }}mm; width: 87mm; top: {{ $y + 50 }}mm; font-size: 8.5pt; line-height: 1.4;">Vêtements, jouets, déco… Annonce gratuite et 0 % de commission : vous touchez le prix affiché.</div>

        <div class="abs pill" style="left: {{ $x + 9 }}mm; width: 79mm; top: {{ $y + 66 }}mm; padding: 3mm 4mm; border-radius: 3.5mm;">
            <div class="b" style="font-size: 9.5pt;">Vendu ? Déposez votre colis ici :</div>
            <div class="b" style="font-size: 11pt; margin-top: 0.5mm;">{{ \Illuminate\Support\Str::limit($nom, 34) }}</div>
            @if($adresse)<div style="font-size: 7.5pt; margin-top: 0.3mm;">{{ \Illuminate\Support\Str::limit($adresse, 60) }}</div>@endif
        </div>

        <div class="abs" style="left: {{ $x + 11 }}mm; top: {{ $y + 97 }}mm; width: 36mm; height: 36mm; background: #fff; border-radius: 3mm;"></div>
        <img class="abs" src="{{ $qr }}" alt="QR code vers l’appli Swap’Îles" style="left: {{ $x + 13 }}mm; top: {{ $y + 99 }}mm; width: 32mm; height: 32mm;">
        <div class="abs b" style="left: {{ $x + 52 }}mm; width: 45mm; top: {{ $y + 104 }}mm; font-size: 10.5pt; line-height: 1.3;">Scannez et téléchargez l’appli gratuite</div>
        <div class="abs b lime" style="left: {{ $x + 52 }}mm; width: 45mm; top: {{ $y + 121 }}mm; font-size: 10.5pt;">swapiles.com</div>
    @endforeach
    <div class="coupe-v"></div>
    <div class="coupe-h"></div>
</body>
</html>
