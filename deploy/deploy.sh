#!/usr/bin/env bash
# Actualitza l'aplicació del servidor amb la branca «production» de GitHub.
# S'executa com a root al servidor: /usr/local/bin/deploy-forms-fuab
# No toca el .env ni la carpeta data/ (base de dades), que no són al repositori.
set -euo pipefail

APP=/srv/forms-fuab-fires
BRANCH=production
DEPLOY_USER=fuabdeploy
PHP_FPM=php8.3-fpm

cd "$APP"
before=$(sudo -u "$DEPLOY_USER" git rev-parse --short HEAD)
sudo -u "$DEPLOY_USER" git fetch --quiet origin "$BRANCH"

# Comprova la sintaxi PHP de la versió nova abans de posar-la en marxa
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
sudo -u "$DEPLOY_USER" git archive "origin/$BRANCH" | tar -x -C "$tmp"
if ! find "$tmp" -name '*.php' -print0 | xargs -0 -n1 php -l > "$tmp/lint.log" 2>&1; then
    grep -v '^No syntax errors' "$tmp/lint.log" >&2
    echo "Desplegament aturat: hi ha errors de sintaxi a origin/$BRANCH. El servidor continua amb $before." >&2
    exit 1
fi

sudo -u "$DEPLOY_USER" git reset --quiet --hard "origin/$BRANCH"

# Permisos: el codi és de l'usuari de desplegament; només data/ és escrivible pel servidor web.
# El grup de data/ és el de l'usuari de desplegament perquè git hi pugui gestionar els fitxers del repositori
# (.gitkeep, .htaccess); sense això, el «git reset» falla. No li dona més privilegis dels que ja té: és
# l'amo del codi que executa www-data. El bit setgid manté el grup als fitxers nous (p. ex., el diari de SQLite).
chown -R www-data:"$DEPLOY_USER" "$APP/data"
chmod 2770 "$APP/data"
chown root:www-data "$APP/.env"
chmod 640 "$APP/.env"

# PHP-FPM manté el codi en memòria cau (OPcache): cal recarregar-lo
systemctl reload "$PHP_FPM"

after=$(sudo -u "$DEPLOY_USER" git rev-parse --short HEAD)
echo "Desplegada la versió $(cat VERSION) ($before → $after: $(sudo -u "$DEPLOY_USER" git log -1 --format=%s))"
