#!/bin/sh
# Ruoli: app (PHP-FPM, applica le migrazioni all'avvio), worker (coda), scheduler (outbox e attività pianificate).
set -e
cd /var/www/html
mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
chown -R www-data:www-data storage

php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null

case "${1:-app}" in
  app)
    # Le migrazioni sono applicate solo dal servizio app, prima di accettare richieste.
    php artisan migrate --force
    exec php-fpm
    ;;
  worker)
    exec su -s /bin/sh www-data -c "php artisan queue:work database --sleep=3 --tries=3 --max-time=3600"
    ;;
  scheduler)
    exec su -s /bin/sh www-data -c "php artisan schedule:work"
    ;;
  *)
    exec "$@"
    ;;
esac
