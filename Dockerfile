FROM php:8.5-apache-bookworm
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev unzip \
    && docker-php-ext-install pdo_pgsql && a2enmod rewrite headers \
    && sed -i 's#DocumentRoot /var/www/html#DocumentRoot /var/www/html/public#' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' 'ServerTokens Prod' 'ServerSignature Off' 'Header always set X-Robots-Tag "noindex, nofollow, noarchive"' \
    '<Directory /var/www/html/public>' 'AllowOverride All' 'Options -Indexes' 'SetEnv HTTPS on' '</Directory>' \
    > /etc/apache2/conf-enabled/qa.conf \
    && printf '%s\n' 'display_errors=Off' 'expose_php=Off' 'log_errors=On' > /usr/local/etc/php/conf.d/qa.ini
WORKDIR /var/www/html
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private \
    && composer install --no-interaction --no-dev --prefer-dist --no-scripts --optimize-autoloader \
    && chown -R www-data:www-data bootstrap/cache storage
ENV APP_ENV=staging APP_DEBUG=false APP_NAME=IskoLink DB_CONNECTION=pgsql \
    SESSION_DRIVER=database SESSION_COOKIE=__Host-iskolink_qa SESSION_SECURE_COOKIE=true SESSION_ENCRYPT=true \
    HASH_DRIVER=argon2id CACHE_STORE=database MAIL_MAILER=array LOG_CHANNEL=stderr QUEUE_CONNECTION=database \
    STUDENT_ERASURE_ENABLED=false COLLECTION_ENABLED=false AUTOMATIC_PUBLICATION=false ALERT_MAIL_ENABLED=false
CMD ["sh", "start-qa.sh"]
