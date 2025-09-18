FROM php:8.2-apache

# Install extensions
RUN docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite status

# Configure Apache DocumentRoot (kept default /var/www/html)
WORKDIR /var/www/html

# Xdebug (for local development) - installed but not always enabled
RUN pecl install xdebug || true

# Copy optional Xdebug config (disabled by default)
COPY xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini.disabled
COPY apache-status.conf /etc/apache2/conf-enabled/status.conf

# Entry point to toggle Xdebug via env var
COPY entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint

ENTRYPOINT ["/usr/local/bin/app-entrypoint"]
CMD ["apache2-foreground"]
