#!/bin/bash
set -e
cd /var/www/demo-website
echo Yad555883 | sudo -S -p '' tar -xzf /tmp/deploy-s22.tar.gz -C /var/www/demo-website
echo Yad555883 | sudo -S -p '' chown -R www-data:www-data app config resources routes tools docs storage bootstrap/cache public
echo Yad555883 | sudo -S -p '' chgrp www-data database
echo Yad555883 | sudo -S -p '' chmod 775 database storage bootstrap/cache
echo Yad555883 | sudo -S -p '' find storage bootstrap/cache -type d -exec chmod 775 {} \;
echo Yad555883 | sudo -S -p '' find storage bootstrap/cache -type f -exec chmod 664 {} \;
echo Yad555883 | sudo -S -p '' sudo -u www-data env HOME=/tmp php8.3 artisan view:clear
echo Yad555883 | sudo -S -p '' sudo -u www-data env HOME=/tmp php8.3 artisan config:clear
echo Yad555883 | sudo -S -p '' sudo -u www-data env HOME=/tmp php8.3 artisan route:clear
echo Yad555883 | sudo -S -p '' systemctl reload php8.3-fpm
echo DEPLOY_OK
