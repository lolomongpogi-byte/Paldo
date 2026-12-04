#!/bin/sh
set -eu

port="${PORT:-8080}"
case "$port" in
  ''|*[!0-9]*)
    echo "PORT must be a numeric TCP port." >&2
    exit 1
    ;;
esac

sed -i "s/^Listen 80$/Listen ${port}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${port}>/" /etc/apache2/sites-available/000-default.conf

upload_dir=/var/www/html/private_uploads
mkdir -p "$upload_dir"
chown -R www-data:www-data "$upload_dir"
chmod 700 "$upload_dir"

# Ensure exactly one MPM (prefork, required by mod_php) is enabled.
for m in mpm_event mpm_worker; do a2dismod -f "$m" >/dev/null 2>&1 || true; done
a2enmod mpm_prefork >/dev/null 2>&1 || true

exec apache2-foreground
