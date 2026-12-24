#!/bin/sh
# One image, three jobs: "web", "worker" and "timer".
set -e
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan view:cache --quiet
case "${1:-web}" in
  web)    exec frankenphp run --config /etc/caddy/Caddyfile ;;
  worker) exec php artisan horizon ;;
  timer)  exec php artisan schedule:work ;;
  *)      exec "$@" ;;
esac
