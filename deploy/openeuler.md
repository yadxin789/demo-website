# openEuler 部署指南（PHP 8.3 + Nginx + SQLite）

> **先看这里**：openEuler 24.03 已有官方 PHP 8.3 包，日常部署不必按本文手工编译，直接跑
> `sudo APP_HOST=<服务器IP> ./deploy/install-openeuler.sh` 即可完成装包、FPM 池、HTTPS 站点（443 自签证书）、
> 队列 systemd、cron、SELinux 与防火墙放行；随后 `./deploy/deploy.sh demo` 建库灌演示数据。
> 站点默认 **https://<IP>/**（80 只做 301 跳转），自签证书用 SAN=IP 生成，浏览器首次访问需点"继续"。
> 本文余下内容是手工逐步操作与排错参考（历史 9090 纯 HTTP 方案已废弃）。

目标环境：**openEuler 22.03 LTS / 24.03 LTS**，Nginx 静态托管 + PHP 8.3-FPM，六个产品各一个 SQLite 库。
`deploy/deploy.sh` 会自动识别 openEuler（`/etc/os-release` 含 `euler`），把运行用户切到 `nginx`、FPM 单元切到 `php-fpm`（或 `php83-php-fpm`），并处理 SELinux 上下文；**PHP 版本必须是 8.3.x**，脚本会做闸门检查，8.0/8.1/8.2 直接退出。

> 为什么不能用系统自带的 php：openEuler 22.03 仓库是 PHP 8.0，24.03 是 PHP 8.2，都低于
> 本项目 `composer.json` 的 `"php": "^8.3"`。必须单独装 8.3。

---

## 一、基础组件

```bash
sudo dnf install -y nginx git unzip tar curl policycoreutils-python-utils

# Composer（装到 /usr/local/bin）
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
sudo php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer || \
  echo "若系统无 php，先按第二步装 8.3，再用 /usr/local/php83/bin/php 执行上面这条"

sudo systemctl enable --now nginx
sudo firewall-cmd --permanent --add-service=http
sudo firewall-cmd --permanent --add-service=https
sudo firewall-cmd --reload
```

---

## 二、安装 PHP 8.3（二选一）

### 方案 A：源码编译（openEuler 上最稳，推荐）

```bash
sudo dnf install -y gcc gcc-c++ make autoconf bison re2c \
  libxml2-devel sqlite-devel openssl-devel libcurl-devel \
  libpng-devel libjpeg-turbo-devel freetype-devel oniguruma-devel \
  libzip-devel libicu-devel readline-devel

cd /usr/local/src
sudo curl -LO https://www.php.net/distributions/php-8.3.37.tar.gz
sudo tar xf php-8.3.37.tar.gz && cd php-8.3.37

sudo ./configure --prefix=/usr/local/php83 \
  --with-config-file-path=/usr/local/php83/etc \
  --enable-fpm --with-fpm-user=nginx --with-fpm-group=nginx \
  --with-openssl --with-curl --with-zlib --with-zip --with-bz2 \
  --with-mhash --with-pdo-sqlite --with-sqlite3 --with-gd --with-jpeg --with-freetype \
  --with-mysqli --enable-mbstring --enable-bcmath --enable-exif \
  --enable-intl --enable-pcntl --enable-sockets --enable-opcache --disable-cgi

sudo make -j"$(nproc)" && sudo make install

sudo cp php.ini-production /usr/local/php83/etc/php.ini
sudo cp /usr/local/php83/etc/php-fpm.conf.default /usr/local/php83/etc/php-fpm.conf
sudo cp /usr/local/php83/etc/php-fpm.d/www.conf.default /usr/local/php83/etc/php-fpm.d/www.conf
sudo ln -sf /usr/local/php83/bin/php /usr/local/bin/php8.3
sudo ln -sf /usr/local/php83/bin/php /usr/local/bin/php
```

FPM 池（`/usr/local/php83/etc/php-fpm.d/www.conf`）关键行：

```ini
user = nginx
group = nginx
listen = /run/php-fpm83/www.sock
listen.owner = nginx
listen.group = nginx
listen.mode = 0660
pm = dynamic
pm.max_children = 20
pm.start_servers = 4
pm.min_spare_servers = 2
pm.max_spare_servers = 8
```

> 注意 openEuler 默认没有 `/run/php-fpm83`；用 tmpfiles 让 systemd 每次开机构建，避免重启后 socket 目录消失：

```bash
sudo mkdir -p /run/php-fpm83 && sudo chown nginx:nginx /run/php-fpm83
echo 'd /run/php-fpm83 0755 nginx nginx -' | sudo tee /etc/tmpfiles.d/php-fpm83.conf
```

systemd 单元 `/etc/systemd/system/php-fpm83.service`：

```ini
[Unit]
Description=PHP 8.3 FastCGI Process Manager
After=network.target

[Service]
Type=notify
ExecStart=/usr/local/php83/sbin/php-fpm --nodaemonize --fpm-config /usr/local/php83/etc/php-fpm.conf
ExecReload=/bin/kill -USR2 $MAINPID
Restart=on-failure
LimitNOFILE=65535

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now php-fpm83
sudo systemctl status php-fpm83 --no-pager
/usr/local/php83/bin/php -v        # 必须显示 8.3.x
```

### 方案 B：Remi 仓库（EL9 兼容，可用但依赖官方仓可用性）

```bash
sudo dnf install -y https://rpms.remirepo.net/enterprise/remi-release-9.rpm
sudo dnf install -y php83 php83-php-fpm php83-php-cli php83-php-mbstring php83-php-xml \
  php83-php-pdo php83-php-sqlite3 php83-php-zip php83-php-gd php83-php-bcmath php83-php-intl php83-php-opcache
sudo ln -sf /usr/bin/php83 /usr/bin/php
sudo systemctl enable --now php83-php-fpm
```

此方案下 FPM 单元名是 `php83-php-fpm`，socket 通常是 `/run/php-fpm/www.sock`（`/etc/opt/remi/php83/php-fpm.d/www.conf` 里确认）。`deploy.sh` 会自动挑到 `php83-php-fpm`。

### php.ini 建议（两种方案都要改）

```ini
memory_limit = 256M
upload_max_filesize = 20M
post_max_size = 24M
max_execution_time = 120
date.timezone = Asia/Shanghai
```

---

## 三、Nginx 站点

```bash
sudo cp /var/www/demo-website/deploy/nginx-demo-website.conf /etc/nginx/conf.d/demo-website.conf
# openEuler 的 socket 路径与 Ubuntu 不同，必须替换：
sudo sed -i 's#unix:/run/php/php8.3-fpm.sock#unix:/run/php-fpm83/www.sock#g' /etc/nginx/conf.d/demo-website.conf
# 方案 B（Remi）则替换为 unix:/run/php-fpm/www.sock
sudo nginx -t && sudo systemctl reload nginx
```

`server_name` 按实际域名/IP 改；未备案前用 `_` 或 IP 直接访问。
Nginx 运行用户 openEuler 默认已是 `nginx`，与 FPM 池一致，socket 权限无需额外调整。

---

## 四、SELinux（openEuler 默认 Enforcing）

FPM 写 `storage/`、`bootstrap/cache/`、`database/*.sqlite` 会被拦，表现为登录/写库报
`attempt to write a readonly database` 或 500。`deploy.sh` 已包含下列步骤，手工排障时照抄：

```bash
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/demo-website/(storage|bootstrap/cache|database)(/.*)?"
sudo restorecon -R /var/www/demo-website/storage /var/www/demo-website/bootstrap/cache /var/www/demo-website/database
sudo setsebool -P httpd_can_network_connect 1
```

临时判断是否 SELinux 引起（排障用，不要长期关）：

```bash
sudo setenforce 0 && curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1/ ; sudo setenforce 1
```

---

## 五、部署本项目

```bash
sudo mkdir -p /var/www/demo-website && sudo chown -R nginx:nginx /var/www
cd /var/www/demo-website                 # 代码（git clone 或 rsync 上来）
cp deploy/env.production.example .env
php artisan key:generate
# 编辑 .env：APP_ENV=production、APP_DEBUG=false、APP_URL 填 IP/域名

chmod +x deploy/deploy.sh
./deploy/deploy.sh          # 常规部署
./deploy/deploy.sh demo     # 需要 Shop/EC 演示业务数据时
./deploy/deploy.sh check    # 只读自检
```

脚本会自动：`composer install --no-dev` → 迁移六库（含 ERP 的 BOM 2.0 迁移）→ 空库种子 →
重放 ERP 岗位角色 / Shop Rbac / EC 权限兜底 → 权限与 SELinux → `config/view/event/route` 缓存 →
reload FPM + Nginx。

---

## 六、验收清单

```bash
php -v                                            # 8.3.x
php artisan --version                             # Laravel 12
php -m | grep -E 'pdo_sqlite|sqlite3|mbstring|zip|gd|intl'   # 六个都要有
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1/            # 200 门户首页
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1/erp/login   # 200
sudo tail -n 50 storage/logs/laravel.log          # 无 SQLSTATE / permission denied
```

浏览器侧重点验证：

1. 门户首页 `/` 正常渲染；
2. `/erp/login` 用研发经理（`rnd-manager@demo.com`）登录，侧栏出现 BOM 工作台 / BOM 工程 / BOM 变更 / BOM 文档 / BOM 导出 / BOM 物料库；
3. 打开 `BOM-DM-AS-1001-V1.0`，六类页签、层级树、成本、健康检查、版本快照、ECN、文档、替代料都有数据；
4. 导出一个模板（csv/xlsx 各一次）、打印标签页能出条码。

---

## 七、常见问题

| 现象 | 原因 | 处理 |
| --- | --- | --- |
| `deploy.sh` 报 “当前 PHP 8.2，低于项目要求” | 系统自带 PHP | 按第二节装 8.3，或 `PHP_BIN=/usr/local/php83/bin/php ./deploy/deploy.sh` |
| 502 Bad Gateway | FPM 没起 / socket 路径不一致 | `systemctl status php-fpm83`；核对 `nginx` 里 `fastcgi_pass` 与池 `listen` 完全一致 |
| 登录后 500，日志 `readonly database` | SELinux 或文件权限 | 第四节的 `restorecon` + `chmod 660 database/*.sqlite` |
| 页面白屏、`storage` 报 permission denied | 属主不是 `nginx` | `chown -R nginx:nginx storage bootstrap/cache database` |
| 上传 BOM 文件 413 | `client_max_body_size` 太小 | 调大 `nginx-demo-website.conf` 里的 `client_max_body_size` |
| `php artisan` 命令找不到 sqlite 驱动 | 编译时漏了 `--with-pdo-sqlite` | 重编译或装 `php83-php-sqlite3` |