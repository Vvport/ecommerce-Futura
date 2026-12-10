# Monitorly - backend (Laravel). A mesma imagem roda a API (php-fpm), os workers e o agendador.

# 1) Dependências PHP
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative

# 2) Imagem final
FROM php:8.3-fpm-alpine
RUN apk add --no-cache postgresql-libs libpng freetype libjpeg-turbo \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS postgresql-dev libpng-dev freetype-dev libjpeg-turbo-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql pcntl opcache gd \
 && apk del .build \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-monitorly.ini"
COPY docker/www.conf /usr/local/etc/php-fpm.d/zz-monitorly.conf
COPY docker/entrypoint.sh /usr/local/bin/monitorly-entrypoint

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html
RUN chmod +x /usr/local/bin/monitorly-entrypoint \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

USER www-data
ENTRYPOINT ["monitorly-entrypoint"]
CMD ["api"]
