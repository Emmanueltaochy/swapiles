# Fond de l'affiche vitrine (point relais)

`vitrine.html` est la source du fond `public/images/affiches/vitrine-fond.jpg`.
Le nom du commerce, les horaires et le QR code sont ajoutés par
`resources/views/pdf/affiches/vitrine.blade.php`, dans les zones `zone-commerce`
et `zone-qr` (positions en mm affichées par le script).

Police : Poppins (Google Fonts, licence OFL), fichiers dans `public/fonts/`.

Pour régénérer le fond (300 dpi) :

    node resources/affiches/rendre.cjs "$PWD/resources/affiches/vitrine.html" /tmp/fond.png 3.125
    convert /tmp/fond.png -quality 90 -sampling-factor 4:4:4 public/images/affiches/vitrine-fond.jpg
