# PHP + Apache image for the product. Data lives in the database container; config.php and uploads in volumes.
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev libcurl4-openssl-dev default-mysql-client \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql zip gd \
 && a2enmod rewrite headers deflate \
 && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
 && rm -rf /var/lib/apt/lists/*
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY . /var/www/html/
RUN rm -rf /var/www/html/tests /var/www/html/.git /var/www/html/.github \
 && mkdir -p /var/www/html/data /var/www/html/uploads /var/www/conf \
 && touch /var/www/conf/config.php && ln -sf /var/www/conf/config.php /var/www/html/config.php \
 && chown -R www-data:www-data /var/www/html/data /var/www/html/uploads /var/www/conf
# config.php is written by install.php into the conf volume (an empty file means "not installed yet").
