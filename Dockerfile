FROM php:8.5

WORKDIR /app

# Install composer and required PHP extensions
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    @composer-2 \
    yaml \
    xdebug \
;

RUN cp /usr/local/etc/php/php.ini-development /usr/local/etc/php/php.ini

# Increase memory limit
RUN echo "memory_limit = 512M" > ${PHP_INI_DIR}/conf.d/memory-limit.ini

# Disable XDEBUG by default (only used for code coverage reports)
ENV XDEBUG_MODE=off
