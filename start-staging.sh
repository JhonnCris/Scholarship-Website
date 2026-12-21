#!/bin/sh
set -eu
: "${RENDER_EXTERNAL_HOSTNAME:?Missing assigned hostname}"
export APP_URL="https://$RENDER_EXTERNAL_HOSTNAME"
php artisan package:discover --no-interaction >/dev/null
php staging-check.php
exec apache2-foreground
