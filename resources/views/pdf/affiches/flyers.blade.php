<!doctype html>
<html lang="fr">
<head>@include('pdf.affiches._tete')
<style>
    .flyer { position: absolute; width: 89mm; height: 132mm; padding: 9mm 8mm 0; }
    .coupe-v { position: absolute; left: 105mm; top: 0; height: 297mm; border-left: 0.3mm dashed #cbd5e1; }
    .coupe-h { position: absolute; top: 148.5mm; left: 0; width: 210mm; border-top: 0.3mm dashed #cbd5e1; }
</style>
</head>
<body>
    <div class="coupe-v"></div>
    <div class="coupe-h"></div>
    @foreach([[0, 0], [105, 0], [0, 148.5], [105, 148.5]] as [$x, $y])
        <div class="flyer" style="left: {{ $x }}mm; top: {{ $y }}mm;">
            <div class="c"><img src="{{ $logo }}" alt="Swap’Îles" style="width: 44mm;"></div>
            <div class="b c" style="font-size: 17pt; line-height: 1.2; margin-top: 7mm;">Vendez ce qui dort dans vos placards</div>
            <div class="c gris" style="font-size: 9.5pt; margin-top: 3mm; line-height: 1.4;">Vêtements, jouets, déco… Annonce gratuite et 0 % de commission : vous touchez le prix affiché.</div>

            <div class="teal" style="border-radius: 3mm; padding: 4mm 4.5mm; margin-top: 7mm;">
                <div class="b" style="font-size: 10.5pt;">Vendu ? Déposez votre colis ici :</div>
                <div style="font-size: 10pt; margin-top: 1.5mm;">{{ \Illuminate\Support\Str::limit($nom, 40) }}</div>
                @if($adresse)<div class="clair" style="font-size: 8pt; margin-top: 0.8mm;">{{ \Illuminate\Support\Str::limit($adresse, 70) }}</div>@endif
            </div>

            <table style="width: 100%; margin-top: 8mm;">
                <tr>
                    <td style="width: 33mm;"><img src="{{ $qr }}" alt="QR code vers l’appli Swap’Îles" style="width: 30mm; height: 30mm;"></td>
                    <td style="padding-top: 6mm;">
                        <div class="b" style="font-size: 10.5pt; line-height: 1.3;">Scannez et téléchargez l’appli gratuite</div>
                        <div class="b" style="font-size: 10.5pt; color: #0f766e; margin-top: 2mm;">swapiles.com</div>
                    </td>
                </tr>
            </table>
        </div>
    @endforeach
</body>
</html>
