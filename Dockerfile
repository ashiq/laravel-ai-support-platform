FROM php:8.4-cli-bookworm AS runtime
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libzip-dev unzip \
    && docker-php-ext-install -j2 pdo_pgsql pcntl zip \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /app
FROM runtime AS dependencies
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction
FROM runtime
COPY --from=dependencies /app /app
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 8000
CMD ["php","-S","0.0.0.0:8000","-t","public"]
