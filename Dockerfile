FROM node:22-alpine AS frontend
WORKDIR /app
COPY package.json ./
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm install
RUN npm run build

FROM php:8.4-apache

RUN apt-get update && apt-get install -y \
    libzip-dev \
    unzip \
    ca-certificates \
    && docker-php-ext-install pdo_mysql zip \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV PORT=10000
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -i 's/Listen 80/Listen 10000/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:10000>/' /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/html/public>\nAllowOverride All\nRequire all granted\n</Directory>\n' >> /etc/apache2/apache2.conf

WORKDIR /var/www/html

COPY . .

COPY --from=frontend /app/public/build ./public/build

RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

RUN echo '#!/bin/sh\nset -e\nmkdir -p storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache\nchown -R www-data:www-data storage bootstrap/cache\nexec apache2-foreground' > /usr/local/bin/start-app \
    && chmod +x /usr/local/bin/start-app

EXPOSE 10000

CMD ["/usr/local/bin/start-app"]
