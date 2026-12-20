# syntax=docker/dockerfile:1
# PHP CLI image for the package checks. Override PHP_VERSION to exercise the
# supported range: docker compose build --build-arg PHP_VERSION=8.2
ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-cli

# git + unzip for Composer, zip for fast archive extraction, pdo_pgsql for the
# PostgreSQL tests (pdo_sqlite ships with the base image).
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libzip-dev libpq-dev \
    && docker-php-ext-install zip pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_HOME=/composer \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

WORKDIR /app

CMD ["bash"]
