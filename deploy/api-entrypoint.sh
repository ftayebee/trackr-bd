#!/bin/sh
# Roles: web (HTTP API, runs migrations first), queue, scheduler.
set -e
cd /app

php artisan config:cache --no-ansi
php artisan view:cache --no-ansi

case "${1:-web}" in
  web)
    php artisan migrate --force --no-ansi
    php artisan storage:link --no-ansi 2>/dev/null || true
    exec frankenphp run --config /etc/caddy/Caddyfile
    ;;
  queue)
    exec php artisan queue:work --queue=provision,dns,notify,default --sleep=1 --tries=3 --max-time=3600 --no-ansi
    ;;
  scheduler)
    exec php artisan schedule:work --no-ansi
    ;;
  *)
    exec "$@"
    ;;
esac
