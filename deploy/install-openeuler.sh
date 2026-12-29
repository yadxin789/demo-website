#!/usr/bin/env bash
# ============================================================================
#  demo-website 服务器首次初始化（openEuler 22.03 / 24.03，root 执行）
#
#  做五件事（全部幂等，可重复执行）：
#    1) 装 PHP 8.3 + php-fpm + 扩展 + Nginx（openEuler 官方源，无需第三方源）
#    2) 建站点目录 /var/www/demo-website 与运行用户（nginx）
#    3) 装 php-fpm 池 + nginx 站点（HTTPS，默认 443，自签证书；80 全量跳转）
#    4) 装队列 systemd 单元并开机自启
#    5) 装 /etc/cron.d 定时任务入口（schedule:run 每分钟）
#
#  用法：
#    sudo ./deploy/install-openeuler.sh                     # 默认 /var/www/demo-website + https 443
#    sudo APP_HOST=192.168.2.102 ./deploy/install-openeuler.sh
#    sudo ./deploy/install-openeuler.sh --skip-packages    # 已装过 PHP/Nginx 时跳过装包
#
#  端口/证书可用环境变量覆盖：APP_HTTP_PORT(80) APP_HTTPS_PORT(443) TLS_CERT TLS_KEY
#
#  装完继续：把代码放到 APP_DIR → cp deploy/env.production.example .env → key:generate
#           → ./deploy/deploy.sh demo
# ============================================================================

set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/demo-website}"
APP_HOST="${APP_HOST:-192.168.2.102}"
APP_HTTP_PORT="${APP_HTTP_PORT:-80}"
APP_HTTPS_PORT="${APP_HTTPS_PORT:-443}"
# 内网 CA（自建）：私钥只留在服务器，客户端装 ca.crt 即可消除浏览器告警
PKI_DIR="${PKI_DIR:-/etc/pki/demo-website}"
CA_CERT="${CA_CERT:-$PKI_DIR/ca.crt}"
CA_KEY="${CA_KEY:-$PKI_DIR/ca.key}"
TLS_CERT="${TLS_CERT:-/etc/pki/tls/certs/demo-website.crt}"
TLS_KEY="${TLS_KEY:-/etc/pki/tls/private/demo-website.key}"
# 825 天：贴合主流浏览器对"非公开可信"证书的有效期上限习惯，续签脚本一年跑一次即可
TLS_DAYS="${TLS_DAYS:-825}"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"
SKIP_PACKAGES=0
[ "${1:-}" = "--skip-packages" ] && SKIP_PACKAGES=1

log()  { echo -e "\033[1;36m[install]\033[0m $*"; }
ok()   { echo -e "\033[1;32m[  ok  ]\033[0m $*"; }
warn() { echo -e "\033[1;33m[warn]\033[0m $*"; }
die()  { echo -e "\033[1;31m[fail]\033[0m $*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "请用 root 执行（sudo ./deploy/install-openeuler.sh）"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(dirname "$SCRIPT_DIR")"

# ---------------------------------------------------------------------------
# 1) 依赖
# ---------------------------------------------------------------------------
if [ "$SKIP_PACKAGES" -eq 0 ]; then
  log "安装 PHP 8.3 / php-fpm / 扩展 / Nginx（openEuler 官方源）"
  dnf -y install \
    php php-cli php-fpm php-pdo php-mbstring php-xml php-gd php-bcmath \
    php-intl php-opcache php-mysqlnd php-process php-pecl-zip nginx \
    >/dev/null
  ok "依赖安装完成：$($PHP_BIN -r 'echo PHP_VERSION;') · $(nginx -v 2>&1)"
else
  log "跳过装包（--skip-packages）"
fi

PHP_VER="$($PHP_BIN -r 'echo PHP_VERSION;' 2>/dev/null || echo unknown)"
case "$PHP_VER" in
  8.3.*) ok "PHP 版本符合要求：$PHP_VER" ;;
  *) die "PHP 版本为 $PHP_VER，项目要求 8.3.x" ;;
esac

for ext in pdo_sqlite pdo_mysql mbstring openssl zip intl bcmath; do
  "$PHP_BIN" -m | grep -qi "^${ext}$" || warn "缺少 PHP 扩展：$ext（SQLite/上传/压缩相关功能会报错）"
done

# ---------------------------------------------------------------------------
# 2) 目录与用户
# ---------------------------------------------------------------------------
id nginx >/dev/null 2>&1 || die "系统没有 nginx 用户（Nginx 未装成功？）"
mkdir -p "$APP_DIR"
mkdir -p /run/php-fpm
chown -R nginx:nginx /run/php-fpm
ok "站点目录：$APP_DIR（运行用户 nginx）"

# ---------------------------------------------------------------------------
# 3) php-fpm 池 + nginx 站点
# ---------------------------------------------------------------------------
mkdir -p /etc/php-fpm.d
cp "$SCRIPT_DIR/openeuler/php-fpm-demo-website.conf" /etc/php-fpm.d/demo-website.conf
sed -i "s#/var/www/demo-website#${APP_DIR}#g" /etc/php-fpm.d/demo-website.conf
ok "php-fpm 池：/etc/php-fpm.d/demo-website.conf（socket /run/php-fpm/demo-website.sock）"

if ! grep -q '^include=/etc/php-fpm.d/\*.conf' /etc/php-fpm.conf 2>/dev/null; then
  echo 'include=/etc/php-fpm.d/*.conf' >> /etc/php-fpm.conf
  warn "已在 /etc/php-fpm.conf 追加 include=/etc/php-fpm.d/*.conf"
fi

mkdir -p /etc/nginx/conf.d

# ---------------------------------------------------------------------------
#  内网 CA + 服务器证书（IP 直连没有公网域名，只能自建 CA 并签发 SAN=IP 的证书）
#  - CA 私钥只留在服务器（/etc/pki/demo-website/ca.key，600），仓库里只放 ca.crt
#  - 客户端装一次 ca.crt 到"受信任的根证书颁发机构"，浏览器就不再报不安全
#  - 站点另开 /ca.crt 供内网其他机器下载
# ---------------------------------------------------------------------------
command -v openssl >/dev/null 2>&1 || die "缺少 openssl，无法生成证书"
mkdir -p "$PKI_DIR" "$(dirname "$TLS_CERT")" "$(dirname "$TLS_KEY")"
umask 077

if [ ! -f "$CA_KEY" ] || [ ! -f "$CA_CERT" ]; then
  log "生成内网 CA：CN=demo-website Internal CA（10 年）"
  openssl req -x509 -newkey rsa:4096 -days 3650 -sha256 -nodes \
    -keyout "$CA_KEY" -out "$CA_CERT" \
    -subj "/C=CN/ST=Guangdong/L=Shenzhen/O=demo-website/CN=demo-website Internal CA" \
    -addext "basicConstraints=critical,CA:TRUE,pathlen:0" \
    -addext "keyUsage=critical,keyCertSign,cRLSign" \
    -addext "subjectKeyIdentifier=hash" >/dev/null 2>&1 || die "内网 CA 生成失败"
  chmod 600 "$CA_KEY"
  chmod 644 "$CA_CERT"
  ok "内网 CA：$CA_CERT（私钥 $CA_KEY 仅本机）"
else
  ok "复用已有内网 CA：$CA_CERT"
fi

# 服务器证书：必须由上面这把 CA 签发，否则客户端装了 CA 也仍然告警
if [ ! -f "$TLS_KEY" ] || [ ! -f "$TLS_CERT" ] || ! openssl verify -CAfile "$CA_CERT" "$TLS_CERT" >/dev/null 2>&1; then
  log "由内网 CA 签发服务器证书：CN=${APP_HOST}（SAN=IP:${APP_HOST}，${TLS_DAYS} 天）"
  EXT_FILE="$(mktemp /tmp/demo-website-san.XXXXXX.cnf)"
  cat > "$EXT_FILE" <<EOF
basicConstraints=CA:FALSE
keyUsage=critical,digitalSignature,keyEncipherment
extendedKeyUsage=serverAuth
subjectAltName=IP:${APP_HOST},DNS:${APP_HOST},DNS:dedao-erp
subjectKeyIdentifier=hash
authorityKeyIdentifier=keyid,issuer
EOF
  openssl req -new -newkey rsa:2048 -nodes -keyout "$TLS_KEY" -out /tmp/demo-website.csr \
    -subj "/C=CN/ST=Guangdong/L=Shenzhen/O=demo-website/CN=${APP_HOST}" >/dev/null 2>&1
  openssl x509 -req -in /tmp/demo-website.csr -CA "$CA_CERT" -CAkey "$CA_KEY" -CAcreateserial \
    -out "$TLS_CERT" -days "$TLS_DAYS" -sha256 -extfile "$EXT_FILE" >/dev/null 2>&1 \
    || die "服务器证书签发失败"
  rm -f /tmp/demo-website.csr "$EXT_FILE"
  chmod 600 "$TLS_KEY"
  chmod 644 "$TLS_CERT"
  ok "服务器证书：$TLS_CERT（有效期 ${TLS_DAYS} 天，重启 nginx 生效）"
else
  ok "复用已有服务器证书（已验证由内网 CA 签发）：$TLS_CERT"
fi
umask 022

cp "$SCRIPT_DIR/openeuler/nginx-demo-website.conf" /etc/nginx/conf.d/demo-website.conf
sed -i "s#__APP_DIR__#${APP_DIR}#g; s#__HTTP_PORT__#${APP_HTTP_PORT}#g; s#__HTTPS_PORT__#${APP_HTTPS_PORT}#g; s#__TLS_CERT__#${TLS_CERT}#g; s#__TLS_KEY__#${TLS_KEY}#g; s#__CA_CERT__#${CA_CERT}#g" /etc/nginx/conf.d/demo-website.conf
ok "nginx 站点：/etc/nginx/conf.d/demo-website.conf（https ${APP_HTTPS_PORT}，http ${APP_HTTP_PORT} → 301）"

# 演示站是单入口站点：默认欢迎页会抢占 server_name _ 的匹配
[ -f /etc/nginx/conf.d/default.conf ] && [ ! -f /etc/nginx/conf.d/default.conf.disabled ] && {
  mv /etc/nginx/conf.d/default.conf /etc/nginx/conf.d/default.conf.disabled
  warn "已停用 nginx 默认站点（default.conf → default.conf.disabled）"
}

# SELinux 下 nginx 只能绑定 http_port_t 里的端口；非 80/443 的自定义端口必须先声明，
# 否则 systemctl start nginx 会以 "bind() to 0.0.0.0:<port> failed (13: Permission denied)" 失败
if command -v getenforce >/dev/null 2>&1 && [ "$(getenforce 2>/dev/null || echo Disabled)" = "Enforcing" ]; then
  if command -v semanage >/dev/null 2>&1; then
    ALLOWED_PORTS="$(semanage port -l 2>/dev/null | awk '$1=="http_port_t"{print}' | tr -d ' ')"
    for p in "$APP_HTTP_PORT" "$APP_HTTPS_PORT"; do
      if echo "$ALLOWED_PORTS" | sed 's/tcp//' | grep -qw "$p"; then
        ok "SELinux 已允许 nginx 绑定 ${p}/tcp"
      else
        semanage port -a -t http_port_t -p tcp "$p" >/dev/null 2>&1 \
          || semanage port -m -t http_port_t -p tcp "$p" >/dev/null 2>&1 \
          || warn "SELinux 端口 ${p} 声明失败，需 dnf install policycoreutils-python-utils"
        if semanage port -l 2>/dev/null | awk '$1=="http_port_t"{print}' | sed 's/tcp//' | grep -qw "$p"; then
          ok "SELinux 已放行端口 ${p}"
        else
          warn "SELinux 端口 ${p} 仍未放行"
        fi
      fi
    done
  else
    warn "缺少 semanage，SELinux=Enforcing 时 nginx 可能无法绑定 ${APP_HTTPS_PORT}（dnf install policycoreutils-python-utils）"
  fi
fi

systemctl enable nginx >/dev/null 2>&1 || true
systemctl enable php-fpm >/dev/null 2>&1 || true
nginx -t || die "nginx 配置检查失败，先修 /etc/nginx/conf.d/demo-website.conf"
systemctl restart php-fpm
systemctl restart nginx
ok "php-fpm / nginx 已启动"

# ---------------------------------------------------------------------------
# 4) 队列 systemd 单元
# ---------------------------------------------------------------------------
if [ -f "$SCRIPT_DIR/systemd/demo-website-queue.service" ]; then
  sed "s#/var/www/demo-website#${APP_DIR}#g" \
    "$SCRIPT_DIR/systemd/demo-website-queue.service" > /etc/systemd/system/demo-website-queue.service
  systemctl daemon-reload
  systemctl enable demo-website-queue >/dev/null 2>&1 || true
  ok "队列单元：/etc/systemd/system/demo-website-queue.service（enable，首次部署后 start）"
else
  warn "缺少 deploy/systemd/demo-website-queue.service，跳过队列"
fi

# ---------------------------------------------------------------------------
# 5) 定时任务（cron）
# ---------------------------------------------------------------------------
if [ -f "$SCRIPT_DIR/cron/demo-website.cron" ]; then
  sed "s#/var/www/demo-website#${APP_DIR}#g" "$SCRIPT_DIR/cron/demo-website.cron" > /etc/cron.d/demo-website
  chmod 644 /etc/cron.d/demo-website
  systemctl enable crond >/dev/null 2>&1 || systemctl enable cron >/dev/null 2>&1 || true
  systemctl start crond 2>/dev/null || systemctl start cron 2>/dev/null || warn "crond 启动失败，请检查 systemctl status crond"
  ok "定时任务：/etc/cron.d/demo-website（每分钟 schedule:run）"
else
  warn "缺少 deploy/cron/demo-website.cron，跳过定时任务"
fi

# ---------------------------------------------------------------------------
# 6) SELinux 与防火墙
# ---------------------------------------------------------------------------
if command -v getenforce >/dev/null 2>&1; then
  ENFORCE="$(getenforce 2>/dev/null || echo Disabled)"
  if [ "$ENFORCE" = "Enforcing" ]; then
    log "SELinux=Enforcing：给 SQLite 与 storage 打可写上下文"
    if command -v semanage >/dev/null 2>&1; then
      semanage fcontext -a -t httpd_sys_rw_content_t "${APP_DIR}/(storage|bootstrap/cache|database)(/.*)?" 2>/dev/null || true
      restorecon -R "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" "$APP_DIR/database" 2>/dev/null || true
    elif command -v chcon >/dev/null 2>&1; then
      chcon -R -t httpd_sys_rw_content_t "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" "$APP_DIR/database" 2>/dev/null || true
    fi
    setsebool -P httpd_can_network_connect 1 2>/dev/null || true
    ok "SELinux 上下文已设置"
  else
    ok "SELinux=$ENFORCE，无需上下文设置"
  fi
fi

if systemctl is-active --quiet firewalld; then
  firewall-cmd --permanent --add-port="${APP_HTTP_PORT}/tcp" >/dev/null 2>&1 || true
  firewall-cmd --permanent --add-port="${APP_HTTPS_PORT}/tcp" >/dev/null 2>&1 || true
  firewall-cmd --reload >/dev/null 2>&1 || true
  ok "firewalld 已放行 ${APP_HTTP_PORT}/tcp、${APP_HTTPS_PORT}/tcp"
else
  warn "firewalld 未运行（若外网访问不通，检查云安全组或 iptables）"
fi

# ---------------------------------------------------------------------------
# 7) 自检
# ---------------------------------------------------------------------------
log "自检"
printf '  %-24s %s\n' "PHP" "$($PHP_BIN -r 'echo PHP_VERSION;')"
printf '  %-24s %s\n' "nginx" "$(nginx -v 2>&1 | sed 's#nginx version: ##')"
printf '  %-24s %s\n' "php-fpm" "$(systemctl is-active php-fpm)"
printf '  %-24s %s\n' "nginx" "$(systemctl is-active nginx)"
printf '  %-24s %s\n' "crond" "$(systemctl is-active crond 2>/dev/null || systemctl is-active cron 2>/dev/null || echo inactive)"
printf '  %-24s %s\n' "socket" "$([ -S /run/php-fpm/demo-website.sock ] && echo 存在 || echo '未生成（启动后生成）')"
printf '  %-24s %s\n' "证书主体" "$(openssl x509 -in "$TLS_CERT" -noout -subject 2>/dev/null | sed 's/subject=//' || echo 缺失)"
printf '  %-24s %s\n' "证书签发者" "$(openssl x509 -in "$TLS_CERT" -noout -issuer 2>/dev/null | sed 's/issuer=//' || echo 缺失)"
printf '  %-24s %s\n' "证书有效期至" "$(openssl x509 -in "$TLS_CERT" -noout -enddate 2>/dev/null | sed 's/notAfter=//' || echo 缺失)"
printf '  %-24s %s\n' "链校验(对 CA)" "$(openssl verify -CAfile "$CA_CERT" "$TLS_CERT" 2>/dev/null | tail -1 || echo 失败)"
printf '  %-24s %s\n' "监听端口" "$(ss -tlnp 2>/dev/null | awk -v p=":${APP_HTTPS_PORT}" '$4 ~ p"$" {print $4; exit}')"

ok "初始化完成。下一步：把代码放到 ${APP_DIR}，配 .env，再执行 ./deploy/deploy.sh demo"
log "验证：curl -kI https://${APP_HOST}/"
log "客户端信任：把 ${CA_CERT} 装进「受信任的根证书颁发机构」（或访问 https://${APP_HOST}/ca.crt 下载）"