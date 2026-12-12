# syntax=docker/dockerfile:1
# alotempo web application images (ADR-0034). Base images are pinned by
# digest; refresh them through a reviewed commit, never by floating tags.

FROM php:8.5.13-cli-trixie@sha256:e33c9c494e41d56e18c4e9609b98dbdeac68682916cd7d2917582492a6e15618 AS php-base
RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libpq-dev libzip-dev unzip \
    && docker-php-ext-install -j"$(nproc)" bcmath intl pcntl pdo_pgsql zip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2.9.8@sha256:b09bccd91a78fe8a9ab4b33d707b862e8fe54fec17782e32683ad2a69c46867d /usr/bin/composer /usr/bin/composer
RUN useradd --create-home --uid 10001 alotempo \
    && install -d -o alotempo -g alotempo /app
WORKDIR /app

# Quality gates: the exact dependency set from composer.lock, dev tools
# included, run as an unprivileged user against a real PostgreSQL.
FROM php-base AS test
ENV COMPOSER_HOME=/tmp/composer
COPY --chown=alotempo:alotempo composer.json composer.lock ./
USER alotempo
RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist
COPY --chown=alotempo:alotempo . .
RUN composer dump-autoload --optimize --no-scripts \
    && php artisan package:discover --ansi
# A test container runs once and exits; there is no long-lived process to probe.
HEALTHCHECK NONE
CMD ["php", "artisan", "test"]
