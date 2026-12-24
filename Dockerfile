# Production image of TriadGO: FrankenPHP (web server and PHP in one process, light enough for 0.5 GB)

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
RUN npm run build

FROM dunglas/frankenphp:1-php8.3
RUN install-php-extensions @composer pdo_mysql gd exif intl zip opcache

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
COPY --from=assets /app/public/build ./public/build
COPY deploy/php.ini $PHP_INI_DIR/conf.d/triadgo.ini

# Everything that does not depend on the server settings is prepared here, so a sleeping server wakes up quickly
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && php artisan route:cache \
    && php artisan view:cache \
    && php artisan event:cache \
    && php artisan icons:cache \
    && php artisan filament:cache-components \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R www-data:www-data storage bootstrap/cache public/uploads /data/caddy /config/caddy \
    && (setcap -r /usr/local/bin/frankenphp || true)

USER www-data
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr
CMD ["sh", "deploy/start.sh"]
