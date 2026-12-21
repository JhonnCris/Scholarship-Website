#!/bin/sh
set -eu
: "${RENDER_EXTERNAL_HOSTNAME:?Missing assigned hostname}"
export APP_URL="https://$RENDER_EXTERNAL_HOSTNAME"
php artisan package:discover --no-interaction >/dev/null
if [ "$APP_ENV" = production ]; then
    [ "$MONSTERASP_STAGING" = false ] || exit 1
    [ "$ISKOLINK_RELEASE_ENABLED" = true ] || exit 1
    [ "$SESSION_COOKIE" != __Host-iskolink_beta ] || exit 1
else
    php staging-check.php
fi
exec apache2-foreground
