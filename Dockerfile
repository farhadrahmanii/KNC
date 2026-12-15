# PHP 8.4 & Laravel Dockerfile
FROM php:8.4-fpm

# Install system dependencies & PHP extensions prerequisites
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zip \
    unzip \
    libicu-dev \
    libzip-dev \
    nginx \
    supervisor \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions required by Laravel & Filament
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd intl zip

# Get latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy composer files first to leverage Docker layer caching
COPY composer.json composer.lock ./

# Install PHP dependencies without running scripts
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --prefer-dist

# Copy the rest of the application code
COPY . .

# Generate optimized autoload files WITHOUT running scripts
RUN composer dump-autoload --optimize --no-dev --no-interaction --no-scripts

# Set correct permissions for storage and bootstrap cache
RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Create entrypoint script to handle APP_KEY and cache clearing on startup
RUN echo '#!/bin/sh' > /usr/local/bin/docker-entrypoint.sh \
    && echo 'if [ ! -f .env ] && [ -f .env.example ]; then cp .env.example .env; fi' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'if ! grep -q "APP_KEY=base64" .env 2>/dev/null; then php artisan key:generate --force; fi' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'php artisan config:clear' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'php artisan cache:clear' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'exec php-fpm' >> /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
