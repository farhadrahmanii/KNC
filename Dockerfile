# PHP 8.4 & Laravel Dockerfile
FROM php:8.4-fpm

# Install system dependencies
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
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd intl zip

# Get latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy composer files
COPY composer.json composer.lock ./

# Install PHP dependencies
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --prefer-dist

# Copy application code
COPY . .

# Run dump-autoload
RUN composer dump-autoload --optimize --no-dev --no-interaction --no-scripts

# Create startup script
RUN echo '#!/bin/sh' > /usr/local/bin/docker-entrypoint.sh \
    && echo 'mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'chown -R www-data:www-data storage bootstrap/cache' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'chmod -R 775 storage bootstrap/cache' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'if [ ! -f .env ]; then cp .env.example .env; fi' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'if [ -z "$APP_KEY" ] && ! grep -q "APP_KEY=base64" .env; then php artisan key:generate --force; fi' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'php artisan migrate --force' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'php artisan config:clear' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'php artisan cache:clear' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'exec php-fpm' >> /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
