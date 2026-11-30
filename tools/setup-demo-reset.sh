#!/bin/bash
set -e
PW='Yad555883'
S() { echo "$PW" | sudo -S -p '' "$@"; }

cd /var/www/demo-website
S tar -xzf /tmp/deploy-s23.tar.gz -C /var/www/demo-website
S chown -R www-data:www-data app config resources routes tools docs storage bootstrap/cache public
S chgrp www-data database
S chmod 775 database storage bootstrap/cache
S find storage bootstrap/cache -type d -exec chmod 775 {} \;
S find storage bootstrap/cache -type f -exec chmod 664 {} \;

# 1) 基线库放到 webroot 之外，只读给 www-data
S mkdir -p /var/lib/demo-baseline
for c in erp pm shop mes hr; do
  S cp "/tmp/demo-baseline-$c.sqlite" "/var/lib/demo-baseline/$c.sqlite"
  S chown www-data:www-data "/var/lib/demo-baseline/$c.sqlite"
  S chmod 644 "/var/lib/demo-baseline/$c.sqlite"
done

# 2) 复位脚本（先写 /tmp，再 sudo 安装，避免密码走 stdin 污染文件）
cat > /tmp/demo-reset.sh <<'EOS'
#!/bin/bash
# 演示站每日零点复位：五个演示库覆盖回基线，portal 线索库保留
cd /var/www/demo-website || exit 1
exec sudo -u www-data env HOME=/tmp DEMO_BASELINE_DIR=/var/lib/demo-baseline \
    /usr/bin/php8.3 artisan demo:reset --force "$@"
EOS
S install -m 755 -o root -g root /tmp/demo-reset.sh /usr/local/bin/demo-reset.sh

# 3) cron：每天 00:00（服务器时区 Asia/Shanghai）
cat > /tmp/demo-website-reset.cron <<'EOC'
# demo-website 演示数据每日零点复位（S23）
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
0 0 * * * root /usr/local/bin/demo-reset.sh >> /var/log/demo-website-reset.log 2>&1
EOC
S install -m 644 -o root -g root /tmp/demo-website-reset.cron /etc/cron.d/demo-website-reset

# 4) 手动跑一次，验证复位链路
S touch /var/log/demo-website-reset.log
S chmod 666 /var/log/demo-website-reset.log
S truncate -s 0 /var/log/demo-website-reset.log
/usr/local/bin/demo-reset.sh || true

# 5) 清缓存 + 重载 FPM
S sudo -u www-data env HOME=/tmp php8.3 artisan view:clear >/dev/null
S sudo -u www-data env HOME=/tmp php8.3 artisan config:clear >/dev/null
S sudo -u www-data env HOME=/tmp php8.3 artisan route:clear >/dev/null
S systemctl reload php8.3-fpm

echo SETUP_OK
echo '--- installed script ---'
head -n 5 /usr/local/bin/demo-reset.sh
echo '--- cron ---'
cat /etc/cron.d/demo-website-reset
echo '--- reset log ---'
tail -n 12 /var/log/demo-website-reset.log || true
