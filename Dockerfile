FROM node:26-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY src ./src
COPY app ./app
COPY www ./www
RUN npm run css

FROM php:8.6-fpm AS base

ENV TZ=Europe/Prague
RUN ln -snf /usr/share/zoneinfo/$TZ /etc/localtime

RUN cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini

RUN apt-get update \
	&& apt-get install -y --no-install-recommends libicu-dev \
	&& docker-php-ext-install intl \
	&& rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/knihobox.ini

WORKDIR /var/www/html

FROM base AS vendor
RUN apt-get update \
	&& apt-get install -y --no-install-recommends unzip \
	&& rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --prefer-dist

FROM base AS development

RUN apt-get update \
	&& apt-get install -y --no-install-recommends unzip git \
	&& rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

FROM base AS production

RUN apt-get update \
	&& apt-get install -y --no-install-recommends nginx supervisor \
	&& rm -rf /var/lib/apt/lists/*

COPY docker/nginx.prod.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/knihobox.conf
COPY docker/php-fpm.prod.conf /usr/local/etc/php-fpm.d/zz-knihobox.conf
COPY docker/entrypoint.prod.sh /usr/local/bin/entrypoint.prod.sh
COPY docker/backup-scheduler.sh /usr/local/bin/backup-scheduler.sh
RUN chmod +x /usr/local/bin/entrypoint.prod.sh /usr/local/bin/backup-scheduler.sh

COPY --chown=www-data:www-data . /var/www/html
COPY --from=vendor --chown=www-data:www-data /app/vendor /var/www/html/vendor
COPY --from=assets --chown=www-data:www-data /app/www/css/app.css /var/www/html/www/css/app.css
RUN mkdir -p /var/www/html/temp /var/www/html/log /var/www/html/var \
	&& chown -R www-data:www-data /var/www/html/temp /var/www/html/log /var/www/html/var

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=3s --start-period=10s \
	CMD curl -fsS http://127.0.0.1:8080/sign/in >/dev/null || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.prod.sh"]
