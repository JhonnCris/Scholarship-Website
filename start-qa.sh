#!/bin/sh
set -eu
: "${RENDER_EXTERNAL_HOSTNAME:?Missing QA hostname}" "${DB_URL:?Missing QA database}" "${APP_SECRET:?Missing QA encryption secret}"
export APP_URL="https://$RENDER_EXTERNAL_HOSTNAME"
export APP_KEY="$(php -r 'echo "base64:".base64_encode(hash("sha256",getenv("APP_SECRET"),true));')"
php artisan package:discover --no-interaction
php artisan migrate --force --no-interaction
php artisan db:seed --force --no-interaction
if [ -n "${DEMO_STUDENT:-}" ]; then
    php seed-qa.php
fi
exec apache2-foreground
