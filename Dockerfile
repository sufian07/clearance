# 1. Development and tests
FROM php:8.5-cli-trixie@sha256:50449b46baf90d8009a86cfd34d166d89c9a1b04cb44450f9e736dd9bde541bb AS dev
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpq-dev libicu-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl pcntl \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp/composer
WORKDIR /app

# 2. Packages without the development tools
FROM dev AS packages
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative

# 3. Production: web server and worker in one container
FROM dunglas/frankenphp:1.14.3-php8.5-trixie@sha256:844173728f930a0d5ce86a2b75255b32966b57842f2a302c63fa2c13db687ffb AS prod
RUN install-php-extensions pdo_pgsql intl pcntl opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    # The server may use ports below 1024, which this image does not need. A host that
    # forbids extra privileges, such as Render, would refuse to start it at all.
    && setcap -r "$(command -v frankenphp)"
WORKDIR /app
# The .env file holds development defaults, so production never reads it.
# An empty API_TOKEN or OPERATOR_PASSWORD_HASH locks that door.
ENV APP_ENV=prod APP_DEBUG=0 APP_RUNTIME_OPTIONS='{"disable_dotenv":true}' \
    PORT=8080 PUBLIC_DEMO=0 API_TOKEN= OPERATOR_PASSWORD_HASH= AUTHORITY_TIMEOUT=3
COPY --from=packages /app /app
RUN APP_SECRET=build DATABASE_URL=sqlite:////tmp/build.db AUTHORITY_URL=http://build AUTHORITY_KEY=build \
        php bin/console cache:warmup \
    && mkdir -p var/data && chown -R www-data:www-data var /data /config
USER www-data
EXPOSE 8080
CMD ["script/start.sh"]
