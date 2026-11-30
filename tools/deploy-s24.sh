#!/bin/bash
set -e
PW='Yad555883'
S() { echo "$PW" | sudo -S -p '' "$@"; }

cd /var/www/demo-website
S tar -xzf /tmp/deploy-s24.tar.gz -C /var/www/demo-website
S chown -R www-data:www-data app config resources routes tools docs storage bootstrap/cache public
S chgrp www-data database
S chmod 775 database storage bootstrap/cache
S find storage bootstrap/cache -type d -exec chmod 775 {} \;
S find storage bootstrap/cache -type f -exec chmod 664 {} \;
S sudo -u www-data env HOME=/tmp php8.3 artisan view:clear >/dev/null
S sudo -u www-data env HOME=/tmp php8.3 artisan config:clear >/dev/null
S sudo -u www-data env HOME=/tmp php8.3 artisan route:clear >/dev/null
S systemctl reload php8.3-fpm
echo DEPLOY_OK
