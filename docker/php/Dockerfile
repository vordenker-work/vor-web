FROM php:8.3-fpm-alpine

RUN mkdir -p /tmp/php-sessions \
    && chown www-data:www-data /tmp/php-sessions \
    && chmod 700 /tmp/php-sessions

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-app.ini

WORKDIR /var/www/html

COPY public/ /var/www/html/public/
COPY src/ /var/www/html/src/
COPY templates/ /var/www/html/templates/

RUN chown -R www-data:www-data /var/www/html
