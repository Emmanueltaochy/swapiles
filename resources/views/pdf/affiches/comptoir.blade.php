<!doctype html>
<html lang="fr">
<head>@include('pdf.affiches._tete')</head>
<body>
    <div class="c" style="padding: 11mm 0 7mm;">
        <img src="{{ $logo }}" alt="Swap’Îles" style="width: 52mm;">
    </div>
    <div class="teal c" style="padding: 8mm 6mm 8.5mm;">
        <div class="b" style="font-size: 32pt; letter-spacing: 0.6mm; line-height: 1.05;">POINT RELAIS</div>
        <div class="clair" style="font-size: 12pt; margin-top: 2.5mm;">{{ $nom }}</div>
    </div>

    <div style="margin: 10mm 10mm 0;">
        <div class="b" style="font-size: 15pt; color: #0f766e;">Vous venez chercher un colis ?</div>
        <div style="font-size: 11.5pt; margin-top: 2mm; line-height: 1.4;">Donnez-nous votre <span class="b">code de retrait</span>. Il est dans l’appli Swap’Îles, sur la page de votre commande.</div>
    </div>
    <div style="margin: 8mm 10mm 0;">
        <div class="b" style="font-size: 15pt; color: #0f766e;">Vous déposez un colis ?</div>
        <div style="font-size: 11.5pt; margin-top: 2mm; line-height: 1.4;">Colis fermé et bien emballé, {{ $poids }} kg maximum. Nous le gardons {{ $garde }} jours pour l’acheteur.</div>
    </div>

    <table style="width: 100%; margin-top: 11mm; border-top: 0.4mm solid #ccfbf1;">
        <tr>
            <td style="width: 42mm; padding: 6mm 0 0 10mm;">
                <img src="{{ $qr }}" alt="QR code vers l’appli Swap’Îles" style="width: 30mm; height: 30mm;">
            </td>
            <td style="padding: 8mm 10mm 0 0;">
                <div class="b" style="font-size: 11pt; line-height: 1.3;">Pas encore sur Swap’Îles ?</div>
                <div class="gris" style="font-size: 9pt; margin-top: 1.5mm; line-height: 1.4;">Scannez pour télécharger l’appli gratuite et vendre ce qui dort dans vos placards.</div>
            </td>
        </tr>
    </table>
</body>
</html>
