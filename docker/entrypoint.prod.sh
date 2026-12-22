#!/bin/sh
set -eu

APP_DIR=/var/www/html

mkdir -p "$APP_DIR/var/sessions" "$APP_DIR/var/photos" "$APP_DIR/var/covers" "$APP_DIR/temp" "$APP_DIR/log"

for level in debug info warning error exception critical; do
	touch "$APP_DIR/log/$level.log"
done

chown -R www-data:www-data "$APP_DIR/var" "$APP_DIR/temp" "$APP_DIR/log"

su -s /bin/sh www-data -c "php $APP_DIR/bin/migrate.php"

exec supervisord -c /etc/supervisor/conf.d/knihobox.conf
