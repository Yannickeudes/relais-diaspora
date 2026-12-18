FROM php:8.4-fpm-alpine

# Dépendances système : PostgreSQL, Redis, GD (re-encodage images), intl.
RUN apk add --no-cache \
        postgresql-dev \
        icu-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        zip \
        unzip \
        git \
        curl \
        autoconf \
        $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pgsql \
        gd \
        intl \
        bcmath \
        opcache \
        pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/cache/apk/*

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Dépendances d'abord (cache de couche)
COPY composer.json composer.lock* ./
RUN composer install --no-dev --prefer-dist --no-scripts --no-autoloader || true

COPY . .
RUN composer install --prefer-dist --no-dev --optimize-autoloader \
    && composer dump-autoload --optimize \
    && php artisan package:discover --ansi || true

# Utilisateur non root
RUN addgroup -g 1000 relais && adduser -G relais -u 1000 -D relais \
    && chown -R relais:relais /var/www/html/storage /var/www/html/bootstrap/cache
USER relais

HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD php artisan about --only=environment || exit 1

EXPOSE 9000
CMD ["php-fpm"]
