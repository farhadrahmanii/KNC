# PHP 8.4 & Laravel Dockerfile with Nginx & Supervisor
FROM php:8.4-fpm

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
    nginx \
    supervisor \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd intl zip opcache \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

COPY deploy/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY deploy/php/uploads.ini /usr/local/etc/php/conf.d/zz-uploads.ini

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction --no-scripts

# Configure Nginx for Laravel
RUN echo 'server {\n\
    listen 80;\n\
    server_name omarzaymis.com;\n\
    root /var/www/html/public;\n\
    add_header X-Frame-Options "SAMEORIGIN";\n\
    add_header X-XSS-Protection "1; mode=block";\n\
    add_header X-Content-Type-Options "nosniff";\n\
    index index.php;\n\
    charset utf-8;\n\
    client_max_body_size 36m;\n\
    gzip on;\n\
    gzip_vary on;\n\
    gzip_proxied any;\n\
    gzip_comp_level 5;\n\
    gzip_min_length 1024;\n\
    gzip_types text/css application/javascript text/javascript application/json image/svg+xml font/ttf;\n\
    location ~ ^/(build|css|fonts|images|js|vendor)/ {\n\
        expires 7d;\n\
        access_log off;\n\
        try_files $uri /index.php?$query_string;\n\
    }\n\
    location / {\n\
        try_files $uri $uri/ /index.php?$query_string;\n\
    }\n\
    location = /favicon.ico { access_log off; log_not_found off; }\n\
    location = /robots.txt  { access_log off; log_not_found off; }\n\
    error_page 404 /index.php;\n\
    location ~ \.php$ {\n\
        fastcgi_pass 127.0.0.1:9000;\n\
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;\n\
        include fastcgi_params;\n\
    }\n\
    location ~ /\.(?!well-known).* {\n\
        deny all;\n\
    }\n\
}' > /etc/nginx/sites-available/default

# Configure Supervisor to run Nginx and PHP-FPM
RUN echo '[supervisord]\n\
nodaemon=true\n\
\n\
[program:php-fpm]\n\
command=php-fpm\n\
autostart=true\n\
autorestart=true\n\
stderr_logfile=/var/log/supervisor/php-fpm.err.log\n\
stdout_logfile=/var/log/supervisor/php-fpm.out.log\n\
\n\
[program:nginx]\n\
command=nginx -g "daemon off;"\n\
autostart=true\n\
autorestart=true\n\
stderr_logfile=/var/log/supervisor/nginx.err.log\n\
stdout_logfile=/var/log/supervisor/nginx.out.log' > /etc/supervisor/conf.d/supervisord.conf

# Create startup script for auto-provisioning
RUN echo '#!/bin/sh' > /usr/local/bin/docker-entrypoint.sh \
    && echo 'mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'chown -R www-data:www-data storage bootstrap/cache' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'chmod -R 775 storage bootstrap/cache' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'if [ ! -f .env ]; then cp .env.example .env; fi' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'if [ -z "$APP_KEY" ] && ! grep -q "APP_KEY=base64" .env; then php artisan key:generate --force; fi' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'php artisan config:clear' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'php artisan migrate --force' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'php artisan cache:clear' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'php artisan optimize || php artisan optimize:clear' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'chown -R www-data:www-data storage bootstrap/cache' >> /usr/local/bin/docker-entrypoint.sh \
    && echo 'exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf' >> /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

# Fail the build, not the live site: a failed build leaves the old container running.
RUN nginx -t \
    && php -m | grep -q 'Zend OPcache' \
    && php -r 'exit(ini_get("upload_max_filesize") === "32M" ? 0 : 1);' \
    && sh -n /usr/local/bin/docker-entrypoint.sh

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
