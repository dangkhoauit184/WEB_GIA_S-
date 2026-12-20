#!/bin/sh
set -eu

# Ensure only mpm_prefork is loaded (guards against OverlayFS/Railway resurfacing mpm_event).
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
if [ ! -e /etc/apache2/mods-enabled/mpm_prefork.load ]; then
  ln -sf ../mods-available/mpm_prefork.load /etc/apache2/mods-enabled/mpm_prefork.load
  ln -sf ../mods-available/mpm_prefork.conf /etc/apache2/mods-enabled/mpm_prefork.conf
fi

PORT="${PORT:-80}"
case "$PORT" in
  ''|*[!0-9]*) PORT=80 ;;
esac
if [ "$PORT" -lt 1 ] || [ "$PORT" -gt 65535 ]; then
  PORT=80
fi

if [ "$PORT" != "80" ]; then
  printf 'Listen %s\n' "$PORT" > /etc/apache2/ports.conf
  sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf
fi

mkdir -p /var/www/educenter/backend/writable/cache \
         /var/www/educenter/backend/writable/logs \
         /var/www/educenter/backend/writable/session \
         /var/www/educenter/backend/writable/uploads
chown -R www-data:www-data /var/www/educenter/backend/writable

if [ "${EMAIL_WORKER_ENABLED:-false}" = "true" ] || [ "${EMAIL_WORKER_ENABLED:-0}" = "1" ]; then
  WORKER_INTERVAL="${EMAIL_WORKER_INTERVAL:-300}"
  case "$WORKER_INTERVAL" in
    ''|*[!0-9]*) WORKER_INTERVAL=300 ;;
  esac
  if [ "$WORKER_INTERVAL" -lt 30 ]; then
    WORKER_INTERVAL=30
  fi
  (
    sleep 15
    while true; do
      su -m -s /bin/sh www-data -c "cd /var/www/educenter/backend && /usr/local/bin/php spark educenter:email-worker" || true
      sleep "$WORKER_INTERVAL"
    done
  ) &
fi

exec docker-php-entrypoint "$@"
