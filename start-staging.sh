#!/bin/sh
set -eu
: "${RENDER_EXTERNAL_HOSTNAME:?Missing assigned hostname}"
export APP_URL="https://$RENDER_EXTERNAL_HOSTNAME"
php artisan package:discover --no-interaction >/dev/null
if [ "$APP_ENV" = production ]; then
    [ "$MONSTERASP_STAGING" = false ] || exit 1
    [ "$ISKOLINK_RELEASE_ENABLED" = true ] || exit 1
    [ "$SESSION_COOKIE" != __Host-iskolink_beta ] || exit 1
    # ProductionRelease applies indexing rules by route. Keep the blanket ban on staging.
    sed -i '/^Header always set X-Robots-Tag /d' /etc/apache2/conf-enabled/qa.conf
    printf 'User-agent: *\nAllow: /\nSitemap: %s/sitemap.xml\n' "$APP_URL" > public/robots.txt
else
    php staging-check.php
fi
exec apache2-foreground
