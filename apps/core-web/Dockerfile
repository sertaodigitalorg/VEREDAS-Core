FROM php:8.4-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev libpq-dev libsqlite3-dev libzip-dev \
    && docker-php-ext-install intl pdo_pgsql pdo_sqlite zip \
    && printf 'upload_max_filesize=8M\npost_max_size=60M\nmax_file_uploads=10\n' > /usr/local/etc/php/conf.d/uploads.ini \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY . /app

RUN composer install --no-interaction

EXPOSE 8000

CMD ["sh", "-lc", "composer install --no-interaction && php bin/console doctrine:database:create --if-not-exists --no-interaction && php bin/console doctrine:schema:update --force --no-interaction && if [ ! -f var/.fixtures_loaded ]; then php bin/console doctrine:fixtures:load --no-interaction && touch var/.fixtures_loaded; fi && php -S 0.0.0.0:8000 -t public"]
