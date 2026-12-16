# 8.3 on purpose: what the tests run on. With 8.4, Composer would also pick Symfony 8 for some packages.
FROM dunglas/frankenphp:1-php8.3
RUN install-php-extensions intl pdo_pgsql pdo_sqlite opcache zip && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV APP_ENV=prod APP_DEBUG=0 COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
COPY . .
RUN composer install --no-dev --no-scripts --optimize-autoloader \
    && mkdir -p var /data/caddy /config/caddy && chown -R www-data:www-data var /data/caddy /config/caddy
COPY deploy/Caddyfile /etc/caddy/Caddyfile
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-funpak.ini
USER www-data
# The image's own check looks at Caddy's admin page, which is off.
HEALTHCHECK --interval=10s --start-period=40s --retries=6 CMD curl -fsS http://127.0.0.1:8080/api/v1/info || exit 1
ENTRYPOINT ["sh", "/app/deploy/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
