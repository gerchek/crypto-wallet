#!/bin/sh
set -e

cd /var/www

if [ ! -d "vendor" ]; then
    composer install --optimize-autoloader --no-dev --no-scripts
    composer dump-autoload --optimize
fi

php-fpm
