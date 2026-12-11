#!/usr/bin/env bash
# =============================================================================
#  MyWallet API : mise à jour après un "git push"
#  Usage sur le serveur :  sudo bash /var/www/mywallet/deploy/oracle/update.sh
#  (récupère la dernière version, dépendances, migrations, caches, worker)
# =============================================================================
set -euo pipefail
CONF_FILE=/etc/mywallet-deploy.conf
APP_DIR=/var/www/mywallet
APP_USER=www-data
[ "$(id -u)" -eq 0 ] || { echo "Lancez avec sudo"; exit 1; }
# shellcheck disable=SC1090
[ -f "$CONF_FILE" ] && . "$CONF_FILE"
GIT_BRANCH="${GIT_BRANCH:-main}"
APP_HOME="$(getent passwd "$APP_USER" | cut -d: -f6)"
as_app() { sudo -u "$APP_USER" -H env HOME="$APP_HOME" COMPOSER_HOME="$APP_HOME/.composer" "$@"; }

cd "$APP_DIR"
echo "==> Mode maintenance"
as_app php artisan down --retry=15 || true
trap 'as_app php artisan up || true' EXIT

echo "==> Récupération du code ($GIT_BRANCH)"
as_app git fetch --prune origin
as_app git reset -q --hard "origin/$GIT_BRANCH"
echo "Version : $(as_app git log -1 --format='%h %s')"

echo "==> Dépendances"
as_app composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress

echo "==> Migrations et caches"
as_app php artisan config:clear
as_app php artisan migrate --force
as_app php artisan config:cache
as_app php artisan route:cache || as_app php artisan route:clear
as_app php artisan view:cache
as_app php artisan event:cache || true

echo "==> Redémarrage du worker"
as_app php artisan queue:restart
systemctl reload php8.3-fpm
echo "Mise à jour terminée."
