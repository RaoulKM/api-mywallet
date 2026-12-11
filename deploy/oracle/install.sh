#!/usr/bin/env bash
# =============================================================================
#  MyWallet API : installation complète sur une VM Oracle Cloud (Ubuntu 24.04)
#
#  Installe : PHP 8.3 + extensions, Composer, MariaDB, Nginx, HTTPS (Let's
#  Encrypt), le code Laravel, le .env de production, les migrations, le worker
#  de file d'attente (Supervisor) et le cron du planificateur.
#
#  Le script peut être relancé autant de fois que nécessaire : il ne recrée
#  pas ce qui existe déjà et ne touche pas aux clés que vous avez saisies.
#
#  Usage :
#     sudo bash install.sh
#  Options (variables d'environnement, toutes facultatives) :
#     DOMAIN=api.mondomaine.cm     domaine de l'API (défaut : <ip>.sslip.io)
#     CERTBOT_EMAIL=vous@mail.com  e-mail pour Let's Encrypt (alertes d'expiration)
#     GIT_REPO=...                 dépôt Git (défaut : github.com/RaoulKM/api-mywallet)
#     GIT_BRANCH=main
#     ADMIN_APP_URL=https://mywallet-admin.vercel.app
#  Les valeurs choisies sont gardées dans /etc/mywallet-deploy.conf pour les
#  exécutions suivantes.
# =============================================================================
set -euo pipefail

CONF_FILE=/etc/mywallet-deploy.conf
APP_DIR=/var/www/mywallet
APP_USER=www-data
PHP_VER=8.3

c_green='\033[1;32m'; c_yellow='\033[1;33m'; c_red='\033[1;31m'; c_off='\033[0m'
step() { echo -e "\n${c_green}==> $*${c_off}"; }
warn() { echo -e "${c_yellow}[!] $*${c_off}"; }
die()  { echo -e "${c_red}[x] $*${c_off}" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "Lancez ce script avec sudo : sudo bash install.sh"
export DEBIAN_FRONTEND=noninteractive

# ----------------------------------------------------------------------------
# 0. Paramètres (ligne de commande > fichier de conf > défauts)
# ----------------------------------------------------------------------------
_cli_DOMAIN="${DOMAIN:-}"; _cli_EMAIL="${CERTBOT_EMAIL:-}"; _cli_REPO="${GIT_REPO:-}"
_cli_BRANCH="${GIT_BRANCH:-}"; _cli_ADMIN="${ADMIN_APP_URL:-}"
# shellcheck disable=SC1090
[ -f "$CONF_FILE" ] && . "$CONF_FILE"
DOMAIN="${_cli_DOMAIN:-${DOMAIN:-}}"
CERTBOT_EMAIL="${_cli_EMAIL:-${CERTBOT_EMAIL:-}}"
GIT_REPO="${_cli_REPO:-${GIT_REPO:-https://github.com/RaoulKM/api-mywallet.git}}"
GIT_BRANCH="${_cli_BRANCH:-${GIT_BRANCH:-main}}"
ADMIN_APP_URL="${_cli_ADMIN:-${ADMIN_APP_URL:-https://mywallet-admin.vercel.app}}"
DB_NAME="${DB_NAME:-my_wallet_db}"
DB_USER="${DB_USER:-mywallet}"

step "Détection de l'adresse IP publique"
PUBLIC_IP="$(curl -4 -fsS --max-time 10 https://api.ipify.org || curl -4 -fsS --max-time 10 https://ifconfig.me || true)"
[ -n "$PUBLIC_IP" ] || die "Impossible de lire l'IP publique (la VM a-t-elle accès à Internet ?)"
echo "IP publique : $PUBLIC_IP"
if [ -z "$DOMAIN" ]; then
  DOMAIN="${PUBLIC_IP//./-}.sslip.io"
  warn "Pas de domaine fourni : utilisation de $DOMAIN (gratuit, pointe déjà vers votre IP)."
fi
echo "Domaine de l'API : $DOMAIN"

cat > "$CONF_FILE" <<EOF
DOMAIN="$DOMAIN"
CERTBOT_EMAIL="$CERTBOT_EMAIL"
GIT_REPO="$GIT_REPO"
GIT_BRANCH="$GIT_BRANCH"
ADMIN_APP_URL="$ADMIN_APP_URL"
DB_NAME="$DB_NAME"
DB_USER="$DB_USER"
EOF
chmod 600 "$CONF_FILE"

# ----------------------------------------------------------------------------
# 1. Swap (indispensable sur les petites VM : Composer manque vite de mémoire)
# ----------------------------------------------------------------------------
step "Mémoire d'échange (swap)"
if ! swapon --show | grep -q .; then
  fallocate -l 2G /swapfile || dd if=/dev/zero of=/swapfile bs=1M count=2048
  chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
  echo "Swap de 2 Go créé."
else
  echo "Swap déjà présent."
fi

# ----------------------------------------------------------------------------
# 2. Paquets système
# ----------------------------------------------------------------------------
step "Installation des paquets (PHP $PHP_VER, MariaDB, Nginx, Supervisor, Certbot)"
. /etc/os-release
echo "iptables-persistent iptables-persistent/autosave_v4 boolean true" | debconf-set-selections
echo "iptables-persistent iptables-persistent/autosave_v6 boolean true" | debconf-set-selections
apt-get update -y
if ! apt-cache show "php${PHP_VER}-fpm" >/dev/null 2>&1; then
  # Ubuntu 22.04 et antérieurs : PHP 8.3 vient du dépôt ondrej/php
  apt-get install -y software-properties-common
  add-apt-repository -y ppa:ondrej/php
  apt-get update -y
fi
apt-get install -y \
  nginx mariadb-server supervisor certbot python3-certbot-nginx \
  git unzip curl acl openssl cron iptables-persistent \
  "php${PHP_VER}-fpm" "php${PHP_VER}-cli" "php${PHP_VER}-mysql" "php${PHP_VER}-mbstring" \
  "php${PHP_VER}-xml" "php${PHP_VER}-curl" "php${PHP_VER}-zip" "php${PHP_VER}-bcmath" \
  "php${PHP_VER}-intl" "php${PHP_VER}-gd" "php${PHP_VER}-opcache"
systemctl enable --now nginx mariadb supervisor cron "php${PHP_VER}-fpm"

# ----------------------------------------------------------------------------
# 3. Pare-feu de la VM : les images Ubuntu d'Oracle bloquent tout sauf SSH
#    (en plus de la "Security List" à ouvrir dans la console Oracle)
# ----------------------------------------------------------------------------
step "Ouverture des ports 80 et 443 dans iptables"
for port in 80 443; do
  if ! iptables -C INPUT -p tcp --dport "$port" -m conntrack --ctstate NEW -j ACCEPT 2>/dev/null; then
    reject_line="$(iptables -L INPUT --line-numbers -n | awk '$2=="REJECT"{print $1; exit}')"
    if [ -n "$reject_line" ]; then
      iptables -I INPUT "$reject_line" -p tcp --dport "$port" -m conntrack --ctstate NEW -j ACCEPT
    else
      iptables -A INPUT -p tcp --dport "$port" -m conntrack --ctstate NEW -j ACCEPT
    fi
    echo "Port $port ouvert."
  else
    echo "Port $port déjà ouvert."
  fi
done
netfilter-persistent save >/dev/null

# ----------------------------------------------------------------------------
# 4. Composer
# ----------------------------------------------------------------------------
step "Composer"
if ! command -v composer >/dev/null; then
  tmp="$(mktemp -d)"
  expected="$(curl -fsS https://composer.github.io/installer.sig)"
  curl -fsS -o "$tmp/composer-setup.php" https://getcomposer.org/installer
  actual="$(php -r "echo hash_file('sha384', '$tmp/composer-setup.php');")"
  [ "$expected" = "$actual" ] || die "Signature de l'installeur Composer invalide"
  php "$tmp/composer-setup.php" --quiet --install-dir=/usr/local/bin --filename=composer
  rm -rf "$tmp"
fi
composer --version

# ----------------------------------------------------------------------------
# 5. Récupération du code
#    Dépôt public : clone HTTPS direct.
#    Dépôt privé  : une "deploy key" SSH (lecture seule) est créée ; ajoutez-la
#                   sur GitHub puis relancez le script.
# ----------------------------------------------------------------------------
step "Code source ($GIT_REPO, branche $GIT_BRANCH)"
APP_HOME="$(getent passwd "$APP_USER" | cut -d: -f6)"   # /var/www
mkdir -p "$APP_HOME/.ssh" && chown "$APP_USER:$APP_USER" "$APP_HOME" "$APP_HOME/.ssh" && chmod 700 "$APP_HOME/.ssh"
as_app() { sudo -u "$APP_USER" -H env HOME="$APP_HOME" COMPOSER_HOME="$APP_HOME/.composer" "$@"; }

REPO_URL="$GIT_REPO"
if ! as_app env GIT_TERMINAL_PROMPT=0 git ls-remote "$REPO_URL" >/dev/null 2>&1; then
  # Passe en SSH : https://github.com/u/r.git -> git@github.com:u/r.git
  REPO_URL="$(echo "$GIT_REPO" | sed -E 's#^https://github.com/#git@github.com:#')"
  KEY="$APP_HOME/.ssh/id_ed25519"
  [ -f "$KEY" ] || as_app ssh-keygen -t ed25519 -N "" -C "mywallet-oracle-deploy" -f "$KEY" >/dev/null
  as_app sh -c "ssh-keyscan -t ed25519 github.com >> '$APP_HOME/.ssh/known_hosts' 2>/dev/null; sort -u -o '$APP_HOME/.ssh/known_hosts' '$APP_HOME/.ssh/known_hosts'"
  if ! as_app git ls-remote "$REPO_URL" >/dev/null 2>&1; then
    echo
    warn "Le dépôt est privé. Ajoutez cette clé publique sur GitHub :"
    warn "  Dépôt api-mywallet > Settings > Deploy keys > Add deploy key (lecture seule)"
    echo
    cat "$KEY.pub"
    echo
    warn "Puis relancez : sudo bash install.sh"
    exit 2
  fi
fi

if [ -d "$APP_DIR/.git" ]; then
  as_app git -C "$APP_DIR" remote set-url origin "$REPO_URL"
  as_app git -C "$APP_DIR" fetch --prune origin
  as_app git -C "$APP_DIR" checkout -q "$GIT_BRANCH"
  as_app git -C "$APP_DIR" reset -q --hard "origin/$GIT_BRANCH"
else
  mkdir -p "$APP_DIR" && chown "$APP_USER:$APP_USER" "$APP_DIR"
  as_app git clone -q -b "$GIT_BRANCH" "$REPO_URL" "$APP_DIR"
fi
echo "Version déployée : $(as_app git -C "$APP_DIR" log -1 --format='%h %s')"

# ----------------------------------------------------------------------------
# 6. Base de données MariaDB
# ----------------------------------------------------------------------------
step "Base de données $DB_NAME"
ENV_FILE="$APP_DIR/.env"
env_get() { [ -f "$ENV_FILE" ] && grep -E "^$1=" "$ENV_FILE" | tail -n1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/' || true; }
DB_PASS="$(env_get DB_PASSWORD)"
if [ -z "$DB_PASS" ] || [ "$DB_PASS" = "null" ]; then DB_PASS="$(openssl rand -hex 24)"; fi
mysql -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL
echo "Base et utilisateur prêts (mot de passe aléatoire écrit dans le .env)."

# ----------------------------------------------------------------------------
# 7. Fichier .env de production
# ----------------------------------------------------------------------------
step "Fichier .env"
env_set() {  # env_set CLE valeur : remplace la ligne ou l'ajoute
  local key="$1" val="$2" tmp
  tmp="$(mktemp)"
  awk -v k="$key" -v v="$val" 'BEGIN{done=0}
       $0 ~ "^"k"=" {print k"="v; done=1; next} {print}
       END{if(!done) print k"="v}' "$ENV_FILE" > "$tmp"
  cat "$tmp" > "$ENV_FILE" && rm -f "$tmp"
}
FIRST_ENV=0
if [ ! -f "$ENV_FILE" ]; then
  cp "$APP_DIR/.env.example" "$ENV_FILE"
  FIRST_ENV=1
  # Réglages posés une seule fois (vous pouvez les modifier ensuite)
  env_set LOG_CHANNEL daily
  env_set LOG_LEVEL warning
  env_set ADMIN_APP_URL "$ADMIN_APP_URL"
  env_set QUEUE_CONNECTION database
  env_set CACHE_STORE database
  env_set SESSION_DRIVER database
fi
# Réglages imposés à chaque exécution (sécurité + URL publique)
env_set APP_ENV production
env_set APP_DEBUG false
env_set OTP_EXPOSE_IN_RESPONSE false
env_set APP_URL "https://$DOMAIN"
env_set MOMO_CALLBACK_BASE_URL "https://$DOMAIN"
env_set DB_CONNECTION mysql
env_set DB_HOST 127.0.0.1
env_set DB_PORT 3306
env_set DB_DATABASE "$DB_NAME"
env_set DB_USERNAME "$DB_USER"
env_set DB_PASSWORD "$DB_PASS"
env_set DB_ENGINE InnoDB
chown "$APP_USER:$APP_USER" "$ENV_FILE" && chmod 640 "$ENV_FILE"

# ----------------------------------------------------------------------------
# 8. Dépendances PHP, clé, migrations, caches
# ----------------------------------------------------------------------------
step "Dépendances Composer (sans les paquets de dev)"
cd "$APP_DIR"
as_app composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress

step "Permissions"
chown -R "$APP_USER:$APP_USER" "$APP_DIR"
find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type d -exec chmod 775 {} \;
find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type f -exec chmod 664 {} \;

step "Clé d'application, migrations, lien storage, caches"
if [ -z "$(env_get APP_KEY)" ]; then
  as_app php artisan key:generate --force
fi
as_app php artisan config:clear
as_app php artisan migrate --force
[ -L "$APP_DIR/public/storage" ] || as_app php artisan storage:link
as_app php artisan config:cache
as_app php artisan route:cache || { warn "route:cache impossible, routes non mises en cache"; as_app php artisan route:clear; }
as_app php artisan view:cache
as_app php artisan event:cache || true

# ----------------------------------------------------------------------------
# 9. PHP-FPM : taille des envois (avatars)
# ----------------------------------------------------------------------------
step "Réglages PHP"
cat > "/etc/php/${PHP_VER}/fpm/conf.d/99-mywallet.ini" <<'EOF'
upload_max_filesize = 10M
post_max_size = 12M
memory_limit = 256M
expose_php = Off
EOF
systemctl reload "php${PHP_VER}-fpm"

# ----------------------------------------------------------------------------
# 10. Nginx
# ----------------------------------------------------------------------------
step "Nginx ($DOMAIN)"
SITE=/etc/nginx/sites-available/mywallet
if [ ! -f "$SITE" ] || ! grep -q "server_name $DOMAIN;" "$SITE"; then
  cat > "$SITE" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    root $APP_DIR/public;
    index index.php;
    charset utf-8;
    client_max_body_size 12M;
    server_tokens off;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ ^/index\.php(/|\$) {
        fastcgi_pass unix:/run/php/php${PHP_VER}-fpm.sock;
        fastcgi_split_path_info ^(.+\.php)(/.*)\$;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 60s;
    }

    location ~ /\.(?!well-known).* { deny all; }
}
EOF
fi
ln -sf "$SITE" /etc/nginx/sites-enabled/mywallet
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx

# ----------------------------------------------------------------------------
# 11. Worker de file d'attente (polling MoMo, suite des transferts)
# ----------------------------------------------------------------------------
step "Worker de file d'attente (Supervisor)"
cat > /etc/supervisor/conf.d/mywallet-worker.conf <<EOF
[program:mywallet-worker]
process_name=%(program_name)s_%(process_num)02d
command=php $APP_DIR/artisan queue:work database --sleep=3 --tries=3 --max-time=3600
directory=$APP_DIR
user=$APP_USER
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=60
redirect_stderr=true
stdout_logfile=$APP_DIR/storage/logs/worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=3
EOF
supervisorctl reread >/dev/null
supervisorctl update >/dev/null
supervisorctl restart 'mywallet-worker:*' >/dev/null || supervisorctl start 'mywallet-worker:*'
supervisorctl status 'mywallet-worker:*' || true

# ----------------------------------------------------------------------------
# 12. Cron du planificateur (filet MoMo chaque minute, dépôts auto à 8 h)
# ----------------------------------------------------------------------------
step "Cron du planificateur Laravel"
cat > /etc/cron.d/mywallet <<EOF
* * * * * $APP_USER cd $APP_DIR && php artisan schedule:run >> /dev/null 2>&1
EOF
chmod 644 /etc/cron.d/mywallet

# ----------------------------------------------------------------------------
# 13. HTTPS (Let's Encrypt)
# ----------------------------------------------------------------------------
step "Certificat HTTPS"
RESOLVED="$(getent ahostsv4 "$DOMAIN" | awk '{print $1; exit}' || true)"
if [ "$RESOLVED" != "$PUBLIC_IP" ]; then
  warn "$DOMAIN pointe vers '${RESOLVED:-rien}' et non vers $PUBLIC_IP."
  warn "Créez l'enregistrement DNS A, attendez sa propagation, puis relancez le script."
elif [ -d "/etc/letsencrypt/live/$DOMAIN" ]; then
  certbot --nginx -d "$DOMAIN" --non-interactive --reinstall --redirect >/dev/null && echo "Certificat déjà présent, configuration HTTPS réappliquée."
else
  if [ -n "$CERTBOT_EMAIL" ]; then mail_opt=(-m "$CERTBOT_EMAIL"); else mail_opt=(--register-unsafely-without-email); fi
  if certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos "${mail_opt[@]}" --redirect; then
    echo "HTTPS actif. Le renouvellement est automatique (timer certbot)."
  else
    warn "Certbot a échoué. Vérifiez que le port 80 est ouvert dans la Security List Oracle, puis relancez."
  fi
fi

# ----------------------------------------------------------------------------
# 14. Fin : redémarrage propre du worker et vérification
# ----------------------------------------------------------------------------
as_app php artisan queue:restart >/dev/null || true
step "Vérification"
code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 15 "https://$DOMAIN/up" || true)"
[ "$code" = "200" ] && echo "https://$DOMAIN/up répond 200 : l'API est en ligne." \
                    || warn "https://$DOMAIN/up répond '$code' (normal si le HTTPS n'est pas encore actif)."

missing=()
for k in MOMO_COLLECTION_SUBSCRIPTION_KEY MOMO_COLLECTION_API_USER MOMO_COLLECTION_API_KEY \
         MOMO_DISBURSEMENT_SUBSCRIPTION_KEY MOMO_DISBURSEMENT_API_USER MOMO_DISBURSEMENT_API_KEY; do
  [ -n "$(env_get "$k")" ] || missing+=("$k")
done
mail="$(env_get MAIL_MAILER)"

echo
echo -e "${c_green}=============================================================${c_off}"
echo -e "${c_green} Installation terminée${c_off}"
echo -e "${c_green}=============================================================${c_off}"
echo " URL de l'API        : https://$DOMAIN"
echo " Dossier             : $APP_DIR"
echo " Fichier .env        : $ENV_FILE"
echo " Logs Laravel        : $APP_DIR/storage/logs/"
echo
if [ "${#missing[@]}" -gt 0 ]; then
  warn "Clés MoMo à renseigner dans le .env : ${missing[*]}"
fi
[ "$mail" = "log" ] && warn "MAIL_MAILER=log : les codes de connexion admin ne partent pas par e-mail. Configurez un SMTP (MAIL_*)."
[ "$FIRST_ENV" = "1" ] && warn "Premier lancement : complétez le .env (sudo nano $ENV_FILE) puis relancez sudo bash install.sh"
echo " Premier super admin : sudo -u $APP_USER php $APP_DIR/artisan admin:create vous@exemple.com"
echo " Mettre à jour le code plus tard : sudo bash $APP_DIR/deploy/oracle/update.sh"
