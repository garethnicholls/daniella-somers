#!/bin/sh
set -eu
cd /var/www/html
uploads="$PWD/wp-content/uploads"

serve_home() {
    echo 'Serving standalone public homepage.'
    unset WP_INITIAL_ADMIN_EMAIL WP_INITIAL_ADMIN_PASSWORD
    cp /etc/nginx/public-home.conf /etc/nginx/conf.d/default.conf
    nginx -t
    exec nginx -g 'daemon off;'
}

if ! mountpoint -q "$uploads"; then
    echo 'Persistent uploads volume is unavailable.'
    serve_home
fi
# The official image creates core files and wp-config.php without changing existing uploads.
if ! docker-entrypoint.sh php-fpm -t || [ ! -f wp-config.php ]; then
    echo 'WordPress configuration did not initialise.'
    serve_home
fi
chown www-data:www-data "$uploads"
chmod 0755 "$uploads"
su -s /bin/sh www-data -c 'test -w /var/www/html/wp-content/uploads' || serve_home

for stage in init verify; do
    if ! su -p -s /bin/sh www-data -c "php -d display_errors=0 -d log_errors=0 /usr/local/lib/restore-site.php $stage"; then
        echo 'WordPress setup or verification did not complete.'
        serve_home
    fi
done

# Check for an existing site before accepting web requests.
unset WP_INITIAL_ADMIN_EMAIL WP_INITIAL_ADMIN_PASSWORD
tries=0
until php -d display_errors=0 /usr/local/lib/site-ready.php; do
    tries=$((tries+1))
    [ "$tries" -lt 6 ] || serve_home
    sleep 2
done
nginx -t
nginx
exec php-fpm
