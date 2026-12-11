# Production images for both Laravel apps. Build targets: "admin" (backend + API) and "website".
# Used by docker-compose.yml (Coolify). Build context is the repository root.
FROM php:8.2-apache AS base

COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql intl gd zip bcmath pcntl opcache
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN a2enmod rewrite headers \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY infrastructure/docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY infrastructure/docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY infrastructure/docker/entrypoint.sh /usr/local/bin/app-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/app-entrypoint && chmod +x /usr/local/bin/app-entrypoint

WORKDIR /var/www/portal
COPY portal/packages ./packages
ENTRYPOINT ["app-entrypoint"]
CMD ["web"]

# ---------- Admin: Admin panel, REST API, queue worker, scheduler ----------
FROM base AS admin
# MySQL client for platform:backup; clamdscan sends uploads to the clamav container.
RUN apt-get update \
 && apt-get install -y --no-install-recommends default-mysql-client clamdscan \
 && rm -rf /var/lib/apt/lists/*
COPY infrastructure/docker/mysql-client.cnf /etc/mysql/conf.d/zz-app.cnf
COPY infrastructure/docker/clamd-remote.conf /etc/clamav/clamd-remote.conf
COPY infrastructure/docker/scan-file.sh /usr/local/bin/scan-file
RUN sed -i 's/\r$//' /usr/local/bin/scan-file && chmod +x /usr/local/bin/scan-file

ENV APP_ROOT=/var/www/portal/admin
COPY portal/admin ./admin
RUN cd admin && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
WORKDIR /var/www/portal/admin

# ---------- Website: Lawyer / Client / Law firm portal (no database) ----------
FROM base AS website
ENV APP_ROOT=/var/www/portal/website
COPY portal/website ./website
RUN cd website && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
WORKDIR /var/www/portal/website
