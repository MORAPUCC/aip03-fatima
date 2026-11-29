FROM php:8.2-apache

RUN docker-php-ext-install mysqli pdo pdo_mysql

RUN echo "DirectoryIndex login.php index.php" > /etc/apache2/conf-available/dirindex.conf \
    && a2enconf dirindex

COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

EXPOSE 80