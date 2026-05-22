FROM php:8.2-fpm-alpine

# Install required PHP extensions
RUN apk add --no-cache \
    libpng-dev \
    libzip-dev \
    curl-dev \
    oniguruma-dev \
    && docker-php-ext-install \
    pdo \
    pdo_mysql \
    mbstring \
    curl \
    zip \
    opcache

# PHP config optimizations
RUN echo "opcache.enable=1" >> /usr/local/etc/php/conf.d/opcache.ini \
 && echo "opcache.memory_consumption=128" >> /usr/local/etc/php/conf.d/opcache.ini \
 && echo "opcache.max_accelerated_files=10000" >> /usr/local/etc/php/conf.d/opcache.ini \
 && echo "opcache.validate_timestamps=0" >> /usr/local/etc/php/conf.d/opcache.ini

# Security: disable dangerous functions
RUN echo "disable_functions=exec,system,shell_exec,passthru" >> /usr/local/etc/php/conf.d/security.ini

WORKDIR /var/www/trustora

EXPOSE 9000

CMD ["php-fpm"]
