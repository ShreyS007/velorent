FROM php:8.2-apache

# Install PostgreSQL PDO driver (pdo_pgsql + pgsql) and enable Apache rewrite
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
    && docker-php-ext-install pdo_pgsql pgsql \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY . /var/www/html/

# Ensure runtime writable directories for logs & uploaded vehicle images
RUN mkdir -p /var/www/html/storage/logs /var/www/html/assets/images/vehicles/uploads \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/assets/images/vehicles/uploads \
    && chmod -R 775 /var/www/html/storage /var/www/html/assets/images/vehicles/uploads

# Render injects $PORT (typically 10000); configure Apache to listen on $PORT dynamically
CMD ["sh", "-c", "PORT=${PORT:-80}; sed -i \"s/Listen 80/Listen ${PORT}/\" /etc/apache2/ports.conf && sed -i \"s/:80/:${PORT}/\" /etc/apache2/sites-available/000-default.conf && apache2-foreground"]
