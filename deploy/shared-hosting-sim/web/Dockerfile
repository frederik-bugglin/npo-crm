FROM php:8.4-apache

# Extensions a typical Swiss shared host offers; msmtp routes mail() to the mail catcher.
RUN apt-get update \
 && apt-get install -y --no-install-recommends cron msmtp \
      libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install pdo_mysql mysqli intl zip gd bcmath opcache \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers

COPY php.ini /usr/local/etc/php/conf.d/zz-shared-hosting.ini
COPY site.conf /etc/apache2/sites-available/000-default.conf
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["entrypoint.sh"]
