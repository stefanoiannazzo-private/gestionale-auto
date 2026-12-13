# Immagine di produzione del gestionale: PHP-FPM con il codice, le dipendenze e gli asset compilati.
# Costruita da deploy/docker/docker-compose.yml (contesto: radice del repository).

# --- asset del frontend (Vite) ---
FROM node:22-bookworm-slim AS assets
WORKDIR /src
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build

# --- applicazione ---
FROM php:8.3-fpm-bookworm AS app
ARG WITH_OCR=false
RUN apt-get update \
 && apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype-dev unzip default-mysql-client \
 && if [ "$WITH_OCR" = "true" ]; then apt-get install -y --no-install-recommends tesseract-ocr tesseract-ocr-ita poppler-utils; fi \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql intl gd zip opcache bcmath exif pcntl \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY deploy/docker/php.ini /usr/local/etc/php/conf.d/zz-gestionale.ini

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY --from=assets /src/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
 && rm -rf tests node_modules deploy/docker/*.example .env \
 && chown -R www-data:www-data storage bootstrap/cache

COPY deploy/docker/entrypoint.sh /usr/local/bin/gestionale-entrypoint
RUN chmod +x /usr/local/bin/gestionale-entrypoint
ENTRYPOINT ["gestionale-entrypoint"]
CMD ["app"]

# --- server web: Caddy con i soli file pubblici ---
FROM caddy:2 AS web
COPY --from=app /var/www/html/public /srv/public
COPY deploy/docker/Caddyfile /etc/caddy/Caddyfile
