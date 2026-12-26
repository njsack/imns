# PHP with the extensions IMNS needs, and nothing it does not.
FROM php:8.3-fpm-alpine

RUN apk upgrade --no-cache \
 && apk add --no-cache fcgi icu-libs icu-data-full libpng libjpeg-turbo \
        libwebp \
 && apk add --no-cache --virtual .build $PHPIZE_DEPS \
        icu-dev libpng-dev libjpeg-turbo-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" gd intl opcache pdo_mysql \
 && apk del .build \
 && rm -f /usr/local/etc/php-fpm.d/* \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY php.ini  /usr/local/etc/php/conf.d/zz-imns.ini
COPY fpm.conf /usr/local/etc/php-fpm.d/imns.conf

RUN for x in pdo_mysql mbstring dom fileinfo openssl gd intl; do \
        php -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "$x" \
          || { echo "missing $x"; exit 1; }; \
    done \
 && php-fpm -t

USER www-data
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s \
  CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET \
      cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong
