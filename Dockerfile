# 1. PHP packages
FROM composer:2 AS php-packages
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --ignore-platform-reqs --prefer-dist

# 2. Website files
FROM node:22-alpine AS website
WORKDIR /app
RUN corepack enable
COPY package.json pnpm-lock.yaml ./
RUN pnpm install --frozen-lockfile
COPY . .
RUN pnpm build

# 3. What runs on the server
FROM dunglas/frankenphp:1-php8.4-alpine
RUN install-php-extensions pdo_pgsql intl gd zip opcache pcntl \
    && apk add --no-cache poppler-utils tesseract-ocr tesseract-ocr-data-eng libcap \
    && setcap cap_net_bind_service=+ep /usr/local/bin/frankenphp # Ports 80 and 443 without being root
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
WORKDIR /app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . .
COPY --from=php-packages /app/vendor ./vendor
COPY --from=website /app/public/build ./public/build
RUN composer dump-autoload --no-dev --optimize && rm /usr/bin/composer \
    && adduser -D web && chown -R web storage bootstrap/cache /data /config
ENV SERVER_NAME=:8080 REDIS_CLIENT=predis APP_ENV=production APP_DEBUG=false
USER web
EXPOSE 8080
COPY docker/start.sh /start.sh
ENTRYPOINT ["/bin/sh", "/start.sh"]
CMD ["web"]
HEALTHCHECK CMD wget -qO- http://127.0.0.1:8080/up || exit 1
