#!/bin/sh
set -e
cd /var/www

PORT="${PORT:-10000}"
export PORT

as_app() { su -s /bin/sh www-data -c "$*"; }

# Disk permanen dipasang di /var/www/storage dan awalnya kosong: buat struktur yang dibutuhkan Laravel
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
         storage/logs storage/app/public storage/app/private
find storage ! -user www-data -exec chown www-data:www-data {} +
chown -R www-data:www-data bootstrap/cache

envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/conf.d/default.conf

# Nilai tunggal dari basis data (untuk menunggu siap dan memeriksa keadaan awal)
sql_scalar() {
  php -r '
    try {
      $pdo = new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));
      echo $pdo->query($argv[1])->fetchColumn();
    } catch (Throwable $e) { fwrite(STDERR, $e->getMessage().PHP_EOL); exit(1); }
  ' "$1"
}

echo "Menunggu basis data..."
tries=0
until sql_scalar "SELECT 1" >/dev/null 2>&1; do
  tries=$((tries + 1))
  if [ "$tries" -ge 40 ]; then echo "Basis data tidak dapat dijangkau setelah 2 menit."; exit 1; fi
  sleep 3
done

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  as_app "php artisan migrate --force"

  # Instalasi pertama: buat akun Admin dan profil organisasi dari ADMIN_EMAIL dan ADMIN_PASSWORD
  if [ "$(sql_scalar 'SELECT COUNT(*) FROM users')" = "0" ]; then
    echo "Basis data kosong: menjalankan seeder awal."
    as_app "php artisan db:seed --force"
  fi
fi

as_app "php artisan config:cache"
as_app "php artisan route:cache"
as_app "php artisan view:cache"
as_app "php artisan event:cache"

exec "$@"