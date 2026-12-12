FROM docker.io/dunglas/frankenphp:1.13.0-php8.5-alpine

# Upgrade Alpine OS packages to patch known CRITICAL/HIGH CVEs
RUN apk upgrade --no-cache

# Install PostgreSQL extensions and Composer (removed after build)
RUN install-php-extensions \
    pdo_pgsql \
    pgsql \
    @composer

WORKDIR /app

# Copy dependency definitions first to leverage Docker layer caching
COPY --chown=www-data:www-data composer.json composer.lock ./

# Install Composer dependencies without dev packages and without scripts yet
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# Copy application source code with non-root ownership
COPY --chown=www-data:www-data . .

# Generate optimized autoload files and remove build-only Composer binary/cache
RUN composer dump-autoload --optimize --no-dev \
    && rm -f /usr/local/bin/composer \
    && rm -rf /root/.composer /tmp/pear

# Ensure Laravel and FrankenPHP/Caddy runtime directories are writable by www-data
RUN mkdir -p storage/framework/cache/data storage/framework/cache/locks \
        storage/framework/sessions storage/framework/views storage/logs \
        bootstrap/cache /data/caddy /config/caddy \
    && chown -R www-data:www-data /app /data /config \
    && chmod -R 775 storage bootstrap/cache

ENV SERVER_NAME=":8000"
EXPOSE 8000

USER www-data
