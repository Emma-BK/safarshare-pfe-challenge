FROM php:8.4-fpm-alpine

RUN apk add --no-cache \
    bash \
    icu-dev \
    libzip-dev \
    sqlite-dev \
    mysql-client \
    && docker-php-ext-install pdo_mysql pdo_sqlite intl zip opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-scripts --no-interaction --prefer-dist

COPY . .
RUN chmod +x docker/entrypoint.sh \
    && mkdir -p var/cache var/log \
    && chown -R www-data:www-data var

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["php-fpm"]
