#!/usr/bin/env python3
"""Android : liens swapiles.com qui ouvrent l'appli + retour de connexion swapiles://.

  - App Links vérifiés (autoVerify) : le site sert /.well-known/assetlinks.json.
    On liste les pages concernées : surtout PAS /auth/ (le retour de Google /
    Facebook doit se terminer dans le navigateur du téléphone) ni /admin.
  - swapiles://connexion : retour dans l'appli après la connexion.

Le projet Android étant régénéré à chaque build, le correctif est rejoué. Idempotent.
"""
import pathlib
import sys

manifeste = pathlib.Path("android/app/src/main/AndroidManifest.xml")
if not manifeste.exists():
    print("AndroidManifest.xml introuvable : liens NON ajoutés.")
    sys.exit(0)

source = manifeste.read_text()
if "swapiles-liens" in source:
    print("Liens Android déjà présents.")
    sys.exit(0)

PREFIXES = [
    "/annonce", "/profil", "/recherche", "/live", "/lot", "/stories", "/pour-vous", "/iles",
    "/mon-compte", "/mon-profil", "/mes-annonces", "/gestion-annonces", "/messages", "/favoris",
    "/notifications", "/transactions", "/portefeuille", "/mon-wallet", "/mon-relais", "/checkout",
    "/deposer-une-annonce", "/vendre-en-live", "/meilleurs-dressings", "/vendeurs-suivis",
    "/mes-abonnes", "/invite", "/n/", "/email/verifier", "/mot-de-passe", "/magic-link",
    "/connexion", "/inscription", "/points-relais", "/faq",
]
chemins = '                <data android:path="/" />\n' + "".join(
    f'                <data android:pathPrefix="{p}" />\n' for p in PREFIXES
)
filtres = (
    "            <!-- swapiles-liens : liens swapiles.com et retour de connexion -->\n"
    '            <intent-filter android:autoVerify="true">\n'
    '                <action android:name="android.intent.action.VIEW" />\n'
    '                <category android:name="android.intent.category.DEFAULT" />\n'
    '                <category android:name="android.intent.category.BROWSABLE" />\n'
    '                <data android:scheme="https" />\n'
    '                <data android:host="swapiles.com" />\n'
    + chemins +
    "            </intent-filter>\n"
    "            <intent-filter>\n"
    '                <action android:name="android.intent.action.VIEW" />\n'
    '                <category android:name="android.intent.category.DEFAULT" />\n'
    '                <category android:name="android.intent.category.BROWSABLE" />\n'
    '                <data android:scheme="swapiles" android:host="connexion" />\n'
    "            </intent-filter>\n"
)

# Dans l'activité principale (celle du lanceur), juste avant sa fermeture.
debut = source.find("android.intent.category.LAUNCHER")
fin = source.find("</activity>", debut)
if debut == -1 or fin == -1:
    print("Activité principale introuvable : liens NON ajoutés.")
    sys.exit(0)
source = source[:fin].rstrip(" ") + filtres + "        " + source[fin:]
manifeste.write_text(source)
print("Liens swapiles.com et retour swapiles://connexion ajoutés.")
