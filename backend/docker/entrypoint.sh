#!/bin/sh
set -e
cd /var/www

# Cache konfigurasi, rute, tampilan, dan kejadian: dibuat ulang tiap kontainer mulai
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

exec "$@"