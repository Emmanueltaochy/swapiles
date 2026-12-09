#!/usr/bin/env python3
"""iPhone : liens qui ouvrent l'appli, retour de connexion, « Se connecter avec Apple ».

  1. Associated Domains (applinks:swapiles.com) : un lien swapiles.com ouvre
     l'appli (le site sert /.well-known/apple-app-site-association) ;
  2. Sign in with Apple (com.apple.developer.applesignin) : écran Apple intégré ;
  3. schéma swapiles:// : retour dans l'appli après Google / Facebook, ouverts
     dans le navigateur du téléphone.

Usage (depuis mobile/) :
  python3 scripts/ios-liens-connexion.py                  pose les trois pièces
  python3 scripts/ios-liens-connexion.py --sans-domaines  retire 1 (profil Apple sans Associated Domains)
  python3 scripts/ios-liens-connexion.py --sans-apple     retire 2 (profil Apple sans Sign in with Apple)

À lancer APRÈS ios-push.py (même fichier d'autorisations). Idempotent.
"""
import pathlib
import plistlib
import re
import sys

APP = pathlib.Path("ios/App/App")
PROJET = pathlib.Path("ios/App/App.xcodeproj/project.pbxproj")
AUTORISATIONS = APP / "App.entitlements"
INFO = APP / "Info.plist"
LIGNE = "CODE_SIGN_ENTITLEMENTS = App/App.entitlements;"
DOMAINES = "com.apple.developer.associated-domains"
APPLE = "com.apple.developer.applesignin"


def lire() -> dict:
    if AUTORISATIONS.exists():
        with AUTORISATIONS.open("rb") as f:
            return plistlib.load(f)
    return {}


def ecrire(donnees: dict) -> None:
    with AUTORISATIONS.open("wb") as f:
        plistlib.dump(donnees, f)


def brancher() -> bool:
    source = PROJET.read_text()
    if LIGNE in source:
        return True
    source, n = re.subn(r"(\n(\s*)INFOPLIST_FILE = App/Info\.plist;)", "\\1\n\\2" + LIGNE, source)
    if n == 0:
        print("project.pbxproj : forme inattendue, autorisations NON branchées.")
        return False
    PROJET.write_text(source)
    return True


def poser() -> None:
    if not APP.exists() or not PROJET.exists():
        print("Projet iOS introuvable : liens et connexion NON configurés.")
        return
    donnees = lire()
    donnees[DOMAINES] = ["applinks:swapiles.com", "applinks:www.swapiles.com"]
    donnees[APPLE] = ["Default"]
    ecrire(donnees)
    branche = brancher()

    with INFO.open("rb") as f:
        info = plistlib.load(f)
    types = [t for t in info.get("CFBundleURLTypes", []) if "swapiles" not in t.get("CFBundleURLSchemes", [])]
    types.append({"CFBundleURLName": "com.swapiles.app", "CFBundleURLSchemes": ["swapiles"]})
    info["CFBundleURLTypes"] = types
    with INFO.open("wb") as f:
        plistlib.dump(info, f)
    print("Schéma swapiles:// posé.")
    if branche:
        print("Liens swapiles.com et Se connecter avec Apple : posés.")


def retirer(cle: str, nom: str) -> None:
    donnees = lire()
    if donnees.pop(cle, None) is not None:
        ecrire(donnees)
    print(f"{nom} retiré : ce build ne l'aura PAS (profil Apple sans cette fonction).")


if __name__ == "__main__":
    if "--sans-domaines" in sys.argv:
        retirer(DOMAINES, "Ouverture des liens swapiles.com dans l'appli")
    elif "--sans-apple" in sys.argv:
        retirer(APPLE, "Se connecter avec Apple")
    else:
        poser()
