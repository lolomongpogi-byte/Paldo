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

db_host="${CTU_DB_HOST:-${MYSQLHOST:-127.0.0.1}}"
db_name="${CTU_DB_NAME:-${MYSQLDATABASE:-ctu_bsit_rentals}}"
db_user="${CTU_DB_USER:-${MYSQLUSER:-root}}"
db_password="${CTU_DB_PASSWORD:-${MYSQLPASSWORD:-}}"
db_port="${CTU_DB_PORT:-${MYSQLPORT:-3306}}"

if [ -f /var/www/html/database.sql ] && [ -n "$db_host" ]; then
  table_exists=""
  attempt=0
  while [ "$attempt" -lt 30 ]; do
    table_exists=$(MYSQL_PWD="$db_password" mysql \
      --host="$db_host" --port="$db_port" --user="$db_user" \
      --batch --skip-column-names \
      --execute="SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db_name' AND table_name='users';" 2>/dev/null || true)
    [ "$table_exists" = "1" ] && break
    if [ -z "$table_exists" ] || [ "$table_exists" = "0" ]; then
      if MYSQL_PWD="$db_password" mysql \
        --host="$db_host" --port="$db_port" --user="$db_user" \
        --execute="CREATE DATABASE IF NOT EXISTS \`$db_name\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null &&
        MYSQL_PWD="$db_password" mysql \
          --host="$db_host" --port="$db_port" --user="$db_user" \
          --database="$db_name" < /var/www/html/database.sql 2>/dev/null; then
        break
      fi
    fi
    attempt=$((attempt + 1))
    sleep 2
  done
fi

exec apache2-foreground
