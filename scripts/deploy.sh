#!/usr/bin/env bash
#
# Script de déploiement Swapiles — exécuté SUR LE VPS par GitHub Actions.
#
# Objectifs :
#   1. Ne JAMAIS perdre de données  -> sauvegarde BDD avant tout, migrations additives seulement
#   2. Rester en ligne              -> pas de mode maintenance, rechargement (reload) et non redémarrage
#   3. Être robuste                 -> les étapes optionnelles ne cassent pas le déploiement
#
# Le code est déjà à jour quand ce script tourne (le workflow fait git reset --hard avant).

set -euo pipefail

# Se placer à la racine du projet (le dossier parent de /scripts)
cd "$(dirname "$0")/.."
APP_DIR="$(pwd)"
echo "==> Déploiement Swapiles dans : $APP_DIR"

# Charger nvm si présent (sinon npm/node peuvent être introuvables en session non interactive)
export PATH="$PATH:/usr/local/bin:/usr/bin"
if [ -s "$HOME/.nvm/nvm.sh" ]; then . "$HOME/.nvm/nvm.sh"; fi

# ---------------------------------------------------------------------------
# 0. SAUVEGARDE DE LA BASE DE DONNÉES (filet de sécurité avant migrations)
# ---------------------------------------------------------------------------
BACKUP_DIR="$HOME/swapiles-db-backups"
mkdir -p "$BACKUP_DIR"
if [ -f .env ]; then
  clean() { grep -E "^$1=" .env | head -1 | cut -d= -f2- | sed -e 's/^["'\'']//' -e 's/["'\'']$//' -e 's/\r$//'; }
  DB_CONNECTION="$(clean DB_CONNECTION || true)"
  if [ "${DB_CONNECTION:-mysql}" = "mysql" ]; then
    DB_DATABASE="$(clean DB_DATABASE)"
    DB_USERNAME="$(clean DB_USERNAME)"
    DB_PASSWORD="$(clean DB_PASSWORD)"
    BACKUP_FILE="$BACKUP_DIR/swapiles-$(date +%Y%m%d-%H%M%S).sql"
    echo "==> Sauvegarde BDD -> $BACKUP_FILE"
    if mysqldump --no-tablespaces --single-transaction -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" > "$BACKUP_FILE" 2>/dev/null; then
      gzip -f "$BACKUP_FILE" || true
      echo "    Sauvegarde OK"
    else
      echo "    !! Sauvegarde BDD échouée — on continue (vérifie les identifiants .env)"
      rm -f "$BACKUP_FILE"
    fi
    # Ne conserver que les 15 dernières sauvegardes
    ls -1t "$BACKUP_DIR"/swapiles-*.sql.gz 2>/dev/null | tail -n +16 | xargs -r rm -f
  fi
fi

# ---------------------------------------------------------------------------
# 1. DÉPENDANCES PHP (production)
# ---------------------------------------------------------------------------
echo "==> composer install (prod)"
composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

# ---------------------------------------------------------------------------
# 2. BUILD FRONT-END (Vite)
# ---------------------------------------------------------------------------
if [ -f package.json ]; then
  echo "==> npm ci && npm run build"
  npm ci --no-audit --no-fund
  npm run build
  # Ménage : anciens fichiers de plus de 3 jours (une page ouverte avant le
  # déploiement peut encore les demander : on les garde un peu).
  find public/build/assets -type f -mtime +3 -delete 2>/dev/null || true
fi

# ---------------------------------------------------------------------------
# 3. MIGRATIONS — ADDITIVES UNIQUEMENT (jamais fresh/refresh => zéro perte)
# ---------------------------------------------------------------------------
echo "==> php artisan migrate --force"
php artisan migrate --force

# ---------------------------------------------------------------------------
# 4. LIEN SYMBOLIQUE storage (idempotent, pour les images publiques)
# ---------------------------------------------------------------------------
php artisan storage:link 2>/dev/null || true

# ---------------------------------------------------------------------------
# 5. CACHES D'OPTIMISATION (avec garde-fous pour ne jamais casser le site)
# ---------------------------------------------------------------------------
echo "==> Reconstruction des caches"
php artisan optimize:clear >/dev/null 2>&1 || true
# IMPORTANT : on NE met PAS config:cache en cache tant que du code applicatif
# lit des variables via env() au runtime (Stripe, Colissimo). Avec config:cache,
# ces env() renvoient null. On garde donc la config non cachée (env() fonctionne).
# À réactiver (php artisan config:cache) une fois tous les env() migrés vers config().
php artisan config:clear >/dev/null 2>&1 || true
php artisan view:cache
# route:cache échoue si des routes utilisent des closures : dans ce cas on nettoie
# plutôt que de laisser un cache cassé (le site reste fonctionnel).
if ! php artisan route:cache 2>/dev/null; then
  echo "    route:cache impossible (closures dans les routes) -> route:clear"
  php artisan route:clear || true
fi

# ---------------------------------------------------------------------------
# 5c. QUALITÉ : masquer les annonces publiées sans photo (conversion recherche)
#     Idempotent : après le premier passage il n'en reste plus, les suivants
#     ne font rien. Ne bloque jamais le déploiement.
# ---------------------------------------------------------------------------
php artisan listings:hide-photoless 2>/dev/null || true

# Valider d'office l'e-mail des membres inscrits AVANT la correction de l'envoi
# du lien de confirmation : ils n'ont jamais pu confirmer, ce n'est pas de leur
# fait. Date de coupure figee dans la commande : sans effet sur les nouvelles
# inscriptions, donc sans risque a chaque deploiement.
php artisan users:verify-legacy-emails 2>/dev/null || true

# NOTE : « users:sync-territoire-from-postal » n'est PLUS lancé à chaque
# déploiement. Il réécrivait l'île des membres d'après le code postal enregistré
# (qui peut être une adresse de livraison ailleurs), ce qui faisait basculer des
# comptes sur une autre île sans qu'ils comprennent pourquoi. C'est un outil de
# réparation ponctuel : à lancer à la main, avec --dry-run d'abord.

# Activer le paiement CB sur les annonces des vendeurs déjà en IBAN OK (compte
# Stripe opérationnel) mais dont l'annonce ne proposait pas encore la carte.
# Reste en main propre (pas de Colissimo) mais permet l'achat carte + commission.
php artisan listings:enable-cb-for-stripe-sellers 2>/dev/null || true

# ---------------------------------------------------------------------------
# 6. REDÉMARRER LES WORKERS DE QUEUE (pour qu'ils chargent le nouveau code)
# ---------------------------------------------------------------------------
php artisan queue:restart 2>/dev/null || true

# ---------------------------------------------------------------------------
# 6b. PROSPECTION POINTS RELAIS + DIAGNOSTIC DU PLANIFICATEUR
#     Le planificateur Laravel (cron « schedule:run ») lance les tâches de
#     fond. On vérifie qu'il est installé, et on fait la toute première
#     recherche de commerces ici si aucune n'a encore abouti. Ne bloque jamais.
# ---------------------------------------------------------------------------
WEB_USER="${WEB_USER:-www-data}"
echo "==> Planificateur : utilisateur du déploiement = $(id -un)"
if grep -rqs "schedule:run" /etc/crontab /etc/cron.d /var/spool/cron 2>/dev/null || crontab -l 2>/dev/null | grep -q "schedule:run"; then
  echo "    cron schedule:run trouvé :"
  grep -rhs "schedule:run" /etc/crontab /etc/cron.d /var/spool/cron 2>/dev/null | sed 's/^/      /' || true
  crontab -l 2>/dev/null | grep "schedule:run" | sed 's/^/      /' || true
else
  echo "    !! AUCUN cron schedule:run trouvé : les tâches planifiées ne tournent pas"
fi
COMME_WEB=""
if [ "$(id -u)" = "0" ] && id "$WEB_USER" >/dev/null 2>&1; then COMME_WEB="runuser -u $WEB_USER --"; fi
echo "==> Prospection relais (si aucun commerce enregistré)"
$COMME_WEB timeout 300 php artisan relais:prospects --si-vide --emails=0 2>&1 | sed 's/^/    /' || true
# Recherche des e-mails sur les sites, en arrière-plan (plusieurs minutes).
setsid nohup $COMME_WEB php artisan relais:prospects --sans-import --emails=150 >/dev/null 2>&1 < /dev/null &

echo "==> Colissimo : bordereaux en échec (codes Colissimo, sans données personnelles)"
$COMME_WEB timeout 60 php artisan colissimo:diagnostic 2>&1 | sed 's/^/    /' || true
echo "==> Commerces candidats point relais (demandes reçues sur contact@)"
$COMME_WEB timeout 120 php artisan relais:candidatures-importer 2>&1 | sed 's/^/    /' || true
echo "==> Agent directeur"
# Première recherche des organismes publics (annuaire officiel) si la liste est vide.
$COMME_WEB timeout 240 php artisan agent:directeur annuaire --si-vide 2>&1 | sed 's/^/    /' || true
# Nouveau tri des réponses reçues quand les règles changent (une seule fois).
$COMME_WEB timeout 240 php artisan agent:directeur retrier 2>&1 | sed 's/^/    /' || true
# Résumé du jour (une fois par jour au plus) : vérifie aussi que l'IA répond.
$COMME_WEB timeout 150 php artisan agent:directeur rapport --sans-envoi --si-absent 2>&1 | sed 's/^/    /' || true
$COMME_WEB timeout 60 php artisan agent:directeur etat 2>&1 | sed 's/^/    /' || true

# ---------------------------------------------------------------------------
# 6c. DIAGNOSTIC ANONYME DES DERNIÈRES ERREURS
#     Le dépôt est public : on n'affiche JAMAIS le message d'erreur (il peut
#     contenir des données de membres), seulement la date, le type d'erreur et
#     le fichier:ligne du code en cause.
# ---------------------------------------------------------------------------
echo "==> Erreurs des 3 derniers jours, regroupées (type + fichier:ligne uniquement)"
DEPUIS="$(date -d '3 days ago' +%Y-%m-%d 2>/dev/null || echo 2000-01-01)"
for f in $(ls -1t storage/logs/*.log 2>/dev/null | head -2); do
  awk -v depuis="$DEPUIS" '
    function court(x) { sub(/^.*\/(app|resources|routes|vendor|bootstrap|storage)\//, "", x); return x }
    function garder() {
      if (date == "" || substr(date, 1, 10) < depuis) return
      cle = type " | " ou " | code : " appli
      n[cle]++; derniere[cle] = date
    }
    /^\[20[0-9-]+ [0-9:]+\] [a-z]+\.ERROR:/ {
      garder()
      date = substr($0, 2, 19); type = "?"; ou = "?"; appli = "?"
      if (match($0, /\[object\] \([A-Za-z0-9_\\]+/)) type = substr($0, RSTART + 10, RLENGTH - 10)
      # Message écrit par le site lui-même (sans exception) : son début seulement,
      # avant les détails, e-mails et numéros masqués.
      if (type == "?") {
        m = $0; sub(/^\[[^]]+\] [a-z]+\.ERROR: /, "", m); sub(/ [{[].*$/, "", m)
        gsub(/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+/, "[e-mail]", m); gsub(/[0-9][0-9][0-9]+/, "#", m)
        if (m != "") type = "« " substr(m, 1, 70) " »"
      }
      if (match($0, / at \/[^ ]+\.php:[0-9]+/)) { ou = court(substr($0, RSTART + 4, RLENGTH - 4)) }
      # Codes techniques sans données personnelles : réponse du serveur mail, code SQL.
      if (match($0, /got code \\?"[0-9]+/)) { c = substr($0, RSTART, RLENGTH); gsub(/[^0-9]/, "", c); type = type " (SMTP " c ")" }
      if (match($0, /SQLSTATE\[[0-9A-Z]+\]: [A-Za-z ,]+: [0-9]+/)) type = type " (" substr($0, RSTART, RLENGTH) ")"
      else if (match($0, /SQLSTATE\[[0-9A-Z]+\] \[[0-9]+\]/)) type = type " (" substr($0, RSTART, RLENGTH) ")"
      if (match($0, /got empty code/)) type = type " (SMTP : connexion coupée)"
      cherche = 1; next
    }
    /^\[20[0-9-]+ [0-9:]+\]/ { garder(); date = ""; cherche = 0; next }
    cherche && /^#[0-9]+ \/[^ ]*\/(app|resources\/views|storage\/framework\/views)\// {
      if (match($0, /\/[^ (]+\.php[(:][0-9]+/)) appli = court(substr($0, RSTART, RLENGTH))
      cherche = 0
    }
    END { garder(); for (c in n) printf "    %s fois, dernière le %s | %s\n", n[c], derniere[c], c }
  ' "$f" | sort -t'|' -k1,1 | tail -n 25
done || true

# ---------------------------------------------------------------------------
# 6d. DIAGNOSTIC DES LIVES (réglages présents ou non, jamais leur valeur)
# ---------------------------------------------------------------------------
echo "==> Chiffres clés (totaux anonymes)"
$COMME_WEB timeout 120 php artisan chiffres:resume --journal 2>&1 | sed 's/^/    /' || true
echo "==> Lives et enregistrement des replays"
timeout 60 php artisan live:diagnostic 2>&1 | sed 's/^/    /' || true

echo "==> Vignettes des photos (listes plus légères)"
$COMME_WEB timeout 30 php artisan vignettes:generer --compter 2>&1 | sed 's/^/    /' || true
$COMME_WEB timeout 90 php artisan vignettes:generer --secondes=60 2>&1 | sed 's/^/    /' || true
# Rattrapage en arrière-plan (10 min max) ; ensuite toutes les 5 min par le planificateur.
setsid nohup $COMME_WEB php artisan vignettes:generer --secondes=600 >/dev/null 2>&1 < /dev/null &
# Lecture seule : règles de cache navigateur du site (pour accélérer l'appli).
for f in $(grep -rls "swapiles" /etc/nginx/sites-enabled 2>/dev/null | head -2); do
  grep -hE "^\s*(location|expires|add_header Cache|try_files|gzip)" "$f" 2>/dev/null | sed 's/^ */    nginx : /' | head -20
done || true

echo "==> Portefeuilles Stripe : activation"
timeout 60 php artisan stripe:activation-diagnostic 2>&1 | sed 's/^/    /' || true

echo "==> Notifications push : doublons"
timeout 60 php artisan push:doublons 2>&1 | sed 's/^/    /' || true
echo "    workers de file actifs : $(pgrep -fc 'artisan queue:work' 2>/dev/null || echo 0)"

echo "==> Dépôt d'annonce : limites d'envoi et envois coupés"
timeout 60 php artisan depot:diagnostic 2>&1 | sed 's/^/    /' || true
grep -rhs "client_max_body_size" /etc/nginx 2>/dev/null | sed 's/^ */    nginx : /' | sort -u | head -5 || true
for ini in /etc/php/*/fpm/php.ini /etc/php/*/fpm/conf.d/*.ini /etc/php/*/fpm/pool.d/*.conf; do
  grep -hsE "^\s*(php_admin_value\[)?(post_max_size|upload_max_filesize|max_file_uploads)" "$ini" 2>/dev/null | sed "s|^|    site (php-fpm) : |"
done | sort -u | head -8 || true

# ---------------------------------------------------------------------------
# 7. PERMISSIONS (le serveur web doit pouvoir écrire dans storage / cache)
# ---------------------------------------------------------------------------
WEB_USER="${WEB_USER:-www-data}"
chown -R "$WEB_USER":"$WEB_USER" storage bootstrap/cache 2>/dev/null || true
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true

# ---------------------------------------------------------------------------
# 8. RECHARGER PHP-FPM ET NGINX (reload = pas de coupure)
# ---------------------------------------------------------------------------
echo "==> Rechargement des services"
if command -v systemctl >/dev/null 2>&1; then
  systemctl reload php8.3-fpm 2>/dev/null || systemctl restart php8.3-fpm 2>/dev/null || true
  systemctl reload nginx 2>/dev/null || true
fi

echo "==> Déploiement terminé ✅"
