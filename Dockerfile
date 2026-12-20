# Swagger UI загружается из контейнера, без внешнего CDN.
FROM node:22-alpine AS assets
WORKDIR /build
COPY package*.json ./
RUN npm ci --omit=dev --ignore-scripts --no-audit --no-fund

FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends unzip \
 && rm -rf /var/lib/apt/lists/* && a2enmod rewrite \
 && sed -i 's|/var/www/html|/var/www/html/public|g' /etc/apache2/sites-available/000-default.conf
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
ENV APP_ENV=production APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE=/var/www/html/database/lab.sqlite \
    SESSION_DRIVER=file CACHE_STORE=file QUEUE_CONNECTION=sync LOG_CHANNEL=stderr LAB_DEMO=1
COPY . .
COPY --from=assets /build/node_modules/swagger-ui-dist node_modules/swagger-ui-dist
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction \
 && php deploy/init.php && chown -R www-data:www-data storage bootstrap/cache database
EXPOSE 80
CMD ["sh","deploy/start.sh"]
