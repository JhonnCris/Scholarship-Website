#!/bin/sh
set -eu
: "${RENDER_EXTERNAL_HOSTNAME:?}"
: "${DRILL_DIGEST:?}"
export APP_URL="https://$RENDER_EXTERNAL_HOSTNAME"
export APP_KEY="base64:$(openssl rand -base64 32)"
export DB_PASSWORD="$(openssl rand -hex 32)"
export DB_USERNAME=iskolink DB_PORT=5432 DB_DATABASE=iskolink_test DB_HOST=127.0.0.1
export DB_SSLMODE=disable APP_ENV=preflight MONSTERASP_STAGING=false LOG_CHANNEL=null MAIL_MAILER=array
export MAIL_FROM_ADDRESS=accounts@iskolink.abrdns.com MAIL_FROM_NAME=IskoLink
pg_ctlcluster "$(ls /etc/postgresql | head -1)" main start
runuser -u postgres -- psql -q -v ON_ERROR_STOP=1 -c "CREATE ROLE iskolink LOGIN PASSWORD '$DB_PASSWORD'" >/dev/null
runuser -u postgres -- createdb -O iskolink iskolink_test
php artisan package:discover --no-interaction >/dev/null
php artisan migrate --force --seed --no-interaction >/dev/null
date +%s >/tmp/isko-start
exec apache2-foreground
