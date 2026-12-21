#!/bin/sh
# Roles: web (default), worker, scheduler, reverb (live chat). Migrations run only in the Admin web container.
set -e
cd "$APP_ROOT"

mkdir -p storage/app storage/logs storage/framework/cache/data storage/framework/sessions \
  storage/framework/views storage/framework/mpdf bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
if [ -d /data ]; then
  mkdir -p /data/private /data/backups
  chown www-data:www-data /data /data/private /data/backups
fi

as_app() { runuser -u www-data -- "$@"; }

as_app php artisan config:cache

case "${1:-web}" in
  web)
    as_app php artisan view:cache
    as_app php artisan route:cache
    if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
      as_app php artisan migrate --force
    fi
    exec apache2-foreground
    ;;
  worker)
    # Run PHP directly as PID 1 so Docker's stop signal reaches Laravel.
    # Recycle on memory pressure, rather than restarting an idle worker hourly.
    exec gosu www-data php artisan queue:work --sleep=1 --tries=3 --timeout=90 --memory=128
    ;;
  reverb)
    exec runuser -u www-data -- php artisan reverb:start --host=0.0.0.0 --port=8080
    ;;
  scheduler)
    exec runuser -u www-data -- php artisan schedule:work
    ;;
  *)
    exec "$@"
    ;;
esac
