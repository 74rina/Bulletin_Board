# PHP-FPM container for the API
FROM php:8.2-fpm 

# Install PDO MySQL extension
RUN docker-php-ext-install pdo_mysql

WORKDIR /var/www/html

# Copy app (for build); compose also mounts volume for dev
COPY . /var/www/html

CMD ["php-fpm"]