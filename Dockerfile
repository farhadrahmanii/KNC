# PHP 8.4 and Laravel Dockerfile
FROM php:8.4-apache

RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libicu-dev \
    libzip-dev \
    zip \
    unzip \
    supervisor \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd intl zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction --no-scripts

RUN sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf /etc/apache2/apache2.conf \
    && a2enmod rewrite \
    && printf '%s\n' '#!/bin/sh' 'set -e' 'mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache' 'chown -R www-data:www-data storage bootstrap/cache' 'chmod -R 775 storage bootstrap/cache' 'if [ ! -f .env ]; then cp .env.example .env; fi' 'if [ -z "$APP_KEY" ] && ! grep -q "^APP_KEY=base64" .env; then php artisan key:generate --force; fi' 'php artisan migrate --force' 'php artisan config:clear' 'php artisan cache:clear' 'exec apache2-foreground' > /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
