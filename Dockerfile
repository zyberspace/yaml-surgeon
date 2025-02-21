FROM php:8.4.4

WORKDIR /app

# Install composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Install required PHP extensions
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    yaml \
;

RUN cp /usr/local/etc/php/php.ini-development /usr/local/etc/php/php.ini
