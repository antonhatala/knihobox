FROM node:26-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY src ./src
COPY app ./app
COPY www ./www
RUN npm run css

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --prefer-dist --ignore-platform-req=ext-intl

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

FROM base AS development

RUN apt-get update \
	&& apt-get install -y --no-install-recommends unzip git \
	&& rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
