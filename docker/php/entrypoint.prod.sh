#!/bin/sh
set -e

cd /var/www

echo "Preparing Laravel production caches..."

su -s /bin/sh www-data -c "php artisan config:cache"
su -s /bin/sh www-data -c "php artisan route:cache"

echo "Starting PHP-FPM..."

exec docker-php-entrypoint "$@"