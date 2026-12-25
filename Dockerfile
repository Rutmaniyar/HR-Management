# syntax=docker/dockerfile:1
FROM --platform=$BUILDPLATFORM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS deps
WORKDIR /build
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache composer install --no-interaction --prefer-dist --no-dev --no-scripts --no-plugins --optimize-autoloader

FROM debian:trixie-slim@sha256:faa19aad47c2bab02ff384beff2e98af8a452d6a089015a639b502e123d48979 AS runtime
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    apache2 ca-certificates libapache2-mod-php8.4 php8.4-cli php8.4-mysql php8.4-curl php8.4-mbstring php8.4-zip php8.4-opcache \
    && rm -rf /var/lib/apt/lists/* /var/www/html/index.html \
    && a2enmod rewrite headers deflate expires remoteip && a2disconf other-vhosts-access-log \
    && printf 'Listen 8080\n' > /etc/apache2/ports.conf
WORKDIR /var/www/html
COPY deploy/docker/site.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/docker/php.ini /etc/php/8.4/apache2/conf.d/99-openhr.ini
COPY deploy/docker/start /usr/local/bin/openhr-start
COPY --from=deps /build/vendor ./vendor
RUN --mount=type=bind,target=/src \
    cp -R /src/app /src/database /src/install /src/public /src/routes /src/cron . \
    && mkdir scripts defaults \
    && cp /src/scripts/backup.php /src/scripts/migrate.php /src/scripts/runtime-grants.php /src/scripts/convert-utc.php scripts/ \
    && cp /src/config/app.php defaults/app.php \
    && cp /src/deploy/docker/probe.php probe.php \
    && chmod 0555 /usr/local/bin/openhr-start \
    && install -d -o www-data -g www-data -m 0750 config storage storage/uploads storage/cache storage/backups storage/sessions storage/logs \
    && php -r 'require "vendor/autoload.php"; foreach (["curl","pdo_mysql","mbstring","zip","openssl","fileinfo"] as $ext) if(!extension_loaded($ext))exit(1);'
ENV OPENHR_CONTAINER=1 OPENHR_UTC_STORAGE=1 TZ=UTC
USER 33:33
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 CMD ["php","-r","exit(@file_get_contents('http://127.0.0.1:8080/healthz') === 'ok' ? 0 : 1);"]
ENTRYPOINT ["/usr/local/bin/openhr-start"]
CMD ["apache2","-DFOREGROUND"]
