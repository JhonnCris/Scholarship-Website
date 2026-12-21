FROM node:24-bookworm-slim AS frontend
WORKDIR /build
COPY package.json package-lock.json vite.config.js ./
COPY resources ./resources
RUN npm ci --ignore-scripts && npm run build

FROM php:8.5-apache-bookworm
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev unzip ca-certificates \
    && docker-php-ext-install pdo_pgsql && a2enmod rewrite headers \
    && sed -i 's#DocumentRoot /var/www/html#DocumentRoot /var/www/html/public#' /etc/apache2/sites-available/000-default.conf \
    && sed -i 's@CustomLog .*@CustomLog /proc/self/fd/1 "%m %>s %D"@' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' 'ServerTokens Prod' 'ServerSignature Off' 'Header always set X-Robots-Tag "noindex, nofollow, noarchive"' \
    '<Directory /var/www/html/public>' 'AllowOverride All' 'Options -Indexes' 'SetEnv HTTPS on' '</Directory>' \
    > /etc/apache2/conf-enabled/qa.conf \
    && printf '%s\n' 'display_errors=Off' 'expose_php=Off' 'log_errors=On' 'zend.exception_ignore_args=On' > /usr/local/etc/php/conf.d/qa.ini
WORKDIR /var/www/html
COPY . .
COPY --from=frontend /build/public/build ./public/build
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private \
    && composer install --no-interaction --no-dev --prefer-dist --no-scripts --optimize-autoloader \
    && chown -R www-data:www-data bootstrap/cache storage
ENV MONSTERASP_STAGING=true DB_SSLMODE=verify-full DB_SSLROOTCERT=/etc/ssl/certs/ca-certificates.crt \
    PGCONNECT_TIMEOUT=10 PGGSSENCMODE=disable APP_ENV=staging APP_DEBUG=false APP_NAME=IskoLink DB_CONNECTION=pgsql \
    SESSION_DRIVER=database SESSION_COOKIE=__Host-iskolink_beta SESSION_SECURE_COOKIE=true SESSION_ENCRYPT=true \
    HASH_DRIVER=argon2id CACHE_STORE=database MAIL_MAILER=array LOG_CHANNEL=stderr QUEUE_CONNECTION=database \
    STUDENT_ERASURE_ENABLED=false COLLECTION_ENABLED=false AUTOMATIC_PUBLICATION=false ALERT_MAIL_ENABLED=false
CMD ["sh", "start-staging.sh"]
