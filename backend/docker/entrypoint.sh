#!/bin/sh
# Prepara o sistema e inicia o papel pedido: api | worker | pagespeed | scheduler
set -e

# Migrações, primeiro admin e primeira sincronização (uma trava no banco evita rodar duas vezes ao mesmo tempo)
php artisan monitorly:setup
php artisan optimize

case "$1" in
  api)       exec php-fpm ;;
  worker)    exec php artisan queue:work --sleep=1 --tries=1 --timeout=120 --memory=256 ;;
  pagespeed) exec php artisan queue:work --queue=pagespeed --sleep=3 --tries=1 --timeout=200 --memory=256 ;;
  scheduler) exec php artisan schedule:work ;;
  *)         exec "$@" ;;
esac
