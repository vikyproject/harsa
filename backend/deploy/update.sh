#!/bin/sh
set -e
cd "$(dirname "$0")/.."

git pull --ff-only
docker compose build
# Migrasi dijalankan dengan kode baru sebelum kontainer lama diganti
docker compose run --rm --no-deps -u www-data app php artisan migrate --force
docker compose up -d
docker compose exec -T -u www-data app php artisan queue:restart
docker image prune -f
echo "Pembaruan selesai."