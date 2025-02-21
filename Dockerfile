FROM php:8.4.4

WORKDIR /app

# Install composer and required PHP extensions
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    @composer-2 \
    yaml \
;

RUN cp /usr/local/etc/php/php.ini-development /usr/local/etc/php/php.ini
