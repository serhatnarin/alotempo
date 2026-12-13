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
CMD ["php", "artisan", "test"]

# Front-end assets, built once from the lock file.
FROM node:22.23.5-trixie-slim@sha256:f0960f8dc047f358e3fb428f36ccba21732194fa5f0cac849f401e63e62fb9e6 AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.ts tsconfig.json ./
COPY resources ./resources
RUN npm run build

# Production dependencies only.
FROM php-base AS vendor
ENV COMPOSER_HOME=/tmp/composer
COPY --chown=alotempo:alotempo composer.json composer.lock ./
USER alotempo
RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader --no-dev --prefer-dist
COPY --chown=alotempo:alotempo . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-scripts \
    && php artisan package:discover --ansi

# The image that runs in ECS (ADR-0036): FrankenPHP serving Laravel on 8080
# as an unprivileged user with a read-only root filesystem; writable paths
# are task scratch volumes.
FROM dunglas/frankenphp:1.14.1-php8.5.13-trixie@sha256:94e4b93b374810913d093166f516a04622bb93129808e6fa7ebbe1f20a2e6a7b AS runtime
RUN install-php-extensions bcmath intl pcntl pdo_pgsql zip \
    && useradd --no-create-home --uid 10001 alotempo \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R alotempo:alotempo /data /config
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-alotempo.ini
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/rds-ca/eu-central-1-bundle.pem /etc/ssl/rds/eu-central-1-bundle.pem
WORKDIR /app
COPY --from=vendor --chown=root:root /app /app
COPY --from=assets --chown=root:root /build/public/build /app/public/build
RUN mkdir -p /app/storage/framework/views /app/storage/framework/cache /app/storage/logs \
    && chown -R alotempo:alotempo /app/storage /app/bootstrap/cache
# The task's writable scratch volumes (workloads web.tf local.scratch_paths;
# scripts/check-scratch-volumes.py keeps both lists equal). The root
# filesystem is read-only at runtime, and Fargate creates each bind volume
# as root 0755 unless the image declares the path here, in which case it
# copies the directory with its owner and contents (ECS developer guide,
# "Use bind mounts").
VOLUME ["/app/bootstrap/cache", "/app/storage/framework/views", "/app/storage/framework/cache", "/app/storage/logs", "/tmp", "/data", "/config"]
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_STDERR_FORMATTER=Monolog\\Formatter\\JsonFormatter \
    DB_SSLMODE=verify-full \
    DB_SSLROOTCERT=/etc/ssl/rds/eu-central-1-bundle.pem \
    XDG_CONFIG_HOME=/config \
    XDG_DATA_HOME=/data
USER alotempo
EXPOSE 8080
HEALTHCHECK --interval=15s --timeout=5s --start-period=30s --retries=3 \
    CMD ["php", "-r", "exit(@file_get_contents('http://127.0.0.1:8080/up') === false ? 1 : 0);"]
ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
