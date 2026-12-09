#!/usr/bin/env python3
"""iPhone : cible minimale iOS 15 (exigée par Xcode 27).

Le modèle Capacitor 7 vise iOS 14.0 ; Xcode 27 refuse d'archiver en dessous de
15.0 (« supported deployment target versions is 15.0 to 27.x »), aussi bien
pour l'appli que pour chaque module (pods). Ce script :
  1. passe IPHONEOS_DEPLOYMENT_TARGET à 15.0 dans le projet de l'appli ;
  2. passe « platform :ios » à 15.0 dans le Podfile ;
  3. ajoute au Podfile un réglage qui force 15.0 sur tous les modules.

À lancer depuis mobile/, après « npx cap sync ios » et avant « pod install ».
Idempotent. iOS 15 couvre tous les iPhone depuis le 6s (2015).
"""
import pathlib
import re

CIBLE = "15.0"
PROJET = pathlib.Path("ios/App/App.xcodeproj/project.pbxproj")
PODFILE = pathlib.Path("ios/App/Podfile")
REPERE = "# swapiles: cible iOS minimale"
BLOC = f"""  {REPERE}
  installer.pods_project.targets.each do |cible|
    cible.build_configurations.each do |config|
      actuelle = config.build_settings['IPHONEOS_DEPLOYMENT_TARGET'].to_f
      if actuelle < {CIBLE}
        config.build_settings['IPHONEOS_DEPLOYMENT_TARGET'] = '{CIBLE}'
      end
    end
  end
"""


def projet() -> None:
    if not PROJET.exists():
        print("project.pbxproj introuvable : cible NON modifiée.")
        return
    source = PROJET.read_text()
    nouveau, n = re.subn(
        r"IPHONEOS_DEPLOYMENT_TARGET = (\d+(?:\.\d+)?);",
        lambda m: m.group(0) if float(m.group(1)) >= float(CIBLE) else f"IPHONEOS_DEPLOYMENT_TARGET = {CIBLE};",
        source,
    )
    PROJET.write_text(nouveau)
    print(f"Projet de l'appli : {n} réglage(s) de cible vérifié(s), minimum iOS {CIBLE}.")


def podfile() -> None:
    if not PODFILE.exists():
        print("Podfile introuvable : cible des modules NON modifiée.")
        return
    source = PODFILE.read_text()
    source = re.sub(r"platform\s+:ios\s*,\s*['\"][\d.]+['\"]", f"platform :ios, '{CIBLE}'", source)
    if REPERE not in source:
        if re.search(r"post_install\s+do\s+\|installer\|", source):
            source = re.sub(r"(post_install\s+do\s+\|installer\|[^\n]*\n)", lambda m: m.group(1) + BLOC, source, count=1)
        else:
            source = source.rstrip("\n") + "\n\npost_install do |installer|\n" + BLOC + "end\n"
    PODFILE.write_text(source)
    print(f"Podfile : plateforme et modules en iOS {CIBLE} minimum.")


if __name__ == "__main__":
    projet()
    podfile()
