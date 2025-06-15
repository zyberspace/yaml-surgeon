FROM php:8.4

WORKDIR /app

# Install composer and required PHP extensions
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    @composer-2 \
    yaml \
    xdebug \
;

RUN cp /usr/local/etc/php/php.ini-development /usr/local/etc/php/php.ini

# Inrease memory limit
RUN echo "memory_limit = 512M" > ${PHP_INI_DIR}/conf.d/memory-limit.ini

# Until php-cs-fixer fully supports PHP 8.4
ENV PHP_CS_FIXER_IGNORE_ENV=1 \
    XDEBUG_MODE=off
