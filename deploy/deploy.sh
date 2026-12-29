#!/usr/bin/env bash
# ============================================================================
#  demo-website 一键部署 / 重部署（五产品单入口演示站）
#
#  适用：Ubuntu 22.04/24.04 或 openEuler 22.03/24.03 + Nginx + PHP 8.3-FPM，
#        SQLite（无 MySQL/Redis 依赖）
#
#  用法（在服务器项目目录）：
#    ./deploy/deploy.sh             常规部署：装依赖、六库迁移、种子、缓存、权限、reload
#    ./deploy/deploy.sh demo        同上，并在空库里补灌 Shop 演示业务数据
#    ./deploy/deploy.sh check       只做健康检查（不写库、不改权限）
#    ./deploy/deploy.sh ops         只装/刷新运维单元（队列 systemd + cron 定时任务）并自检
#    ./deploy/deploy.sh help        帮助
#
#  端口：APP_HTTPS_PORT（默认 443，站点主入口）、APP_HTTP_PORT（默认 80，只做 301 跳转）
#  目录：APP_DIR（默认 /var/www/demo-website）
#  代码更新流程：rsync/git pull 到 $APP_DIR → ./deploy/deploy.sh
#  openEuler 首次装机见 deploy/install-openeuler.sh 与 deploy/openeuler.md
# ============================================================================

set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/demo-website}"
APP_HTTP_PORT="${APP_HTTP_PORT:-80}"
APP_HTTPS_PORT="${APP_HTTPS_PORT:-443}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"

# ---- 发行版探测：Ubuntu 用 www-data/php8.3-fpm，openEuler 用 nginx/php-fpm ----
OS_RELEASE="$(cat /etc/os-release 2>/dev/null || true)"
OS_FAMILY="debian"
if printf '%s' "$OS_RELEASE" | grep -qi 'euler'; then
  OS_FAMILY="euler"
fi

if [ "$OS_FAMILY" = "euler" ]; then
  DEFAULT_WEB_USER="nginx"
  DEFAULT_WEB_GROUP="nginx"
  DEFAULT_FPM_SERVICE="php-fpm"
else
  DEFAULT_WEB_USER="www-data"
  DEFAULT_WEB_GROUP="www-data"
  DEFAULT_FPM_SERVICE="php8.3-fpm"
fi

PHP_BIN="${PHP_BIN:-$(command -v php8.3 || command -v php83 || command -v php)}"
WEB_USER="${WEB_USER:-$DEFAULT_WEB_USER}"
WEB_GROUP="${WEB_GROUP:-$DEFAULT_WEB_GROUP}"
FPM_SERVICE="${FPM_SERVICE:-$DEFAULT_FPM_SERVICE}"

# openEuler/RHEL 系的单元名可能是 php-fpm 或 php83-php-fpm，按实际存在的挑
if ! systemctl list-unit-files "${FPM_SERVICE}.service" >/dev/null 2>&1; then
  for candidate in php-fpm php83-php-fpm php8.3-fpm; do
    if systemctl list-unit-files "${candidate}.service" >/dev/null 2>&1; then
      FPM_SERVICE="$candidate"
      break
    fi
  done
fi

# 六个产品：ERP、PM、Shop、MES、HR、EC 多平台电商统一管理演示系统
PRODUCTS=(erp pm shop mes hr ec)
declare -A TITLE=( [erp]=Erp [pm]=Pm [shop]=Shop [mes]=Mes [hr]=Hr [ec]=Ec )

MODE="${1:-deploy}"
SUDO="$([ "$(id -u)" -eq 0 ] && echo "" || echo "sudo")"

log()  { echo -e "\033[1;36m[deploy]\033[0m $*"; }
ok()   { echo -e "\033[1;32m[ ok ]\033[0m $*"; }
warn() { echo -e "\033[1;33m[warn]\033[0m $*"; }
die()  { echo -e "\033[1;31m[fail]\033[0m $*" >&2; exit 1; }

cd "$APP_DIR" 2>/dev/null || die "项目目录不存在：$APP_DIR"
[ -f artisan ] || die "当前目录不是 Laravel 项目（缺少 artisan）"

# ---- PHP 版本闸门：本项目锁定 PHP 8.3（composer.json 要求 ^8.3）----
check_php() {
  [ -n "${PHP_BIN:-}" ] || die "未找到 php 命令；先安装 PHP 8.3（openEuler 见 deploy/openeuler.md）"
  PHP_VER="$("$PHP_BIN" -r 'echo PHP_VERSION;' 2>/dev/null || echo 'unknown')"
  case "$PHP_VER" in
    8.3.*) ;;
    8.0.*|8.1.*|8.2.*|7.*) die "当前 PHP ${PHP_VER}，低于项目要求；请安装 PHP 8.3.x 并让 PHP_BIN 指向它" ;;
    unknown) die "无法读取 PHP 版本：$PHP_BIN" ;;
    *) warn "当前 PHP ${PHP_VER}，可运行但生产按 PHP 8.3 验收（composer.json 要求 ^8.3）" ;;
  esac
  OS_LABEL="Debian/Ubuntu"
  [ "$OS_FAMILY" = "euler" ] && OS_LABEL="openEuler"
  log "环境：${OS_LABEL} · PHP ${PHP_VER} · FPM ${FPM_SERVICE} · 运行用户 ${WEB_USER}"
}

case "$MODE" in
  help|-h|--help)
    grep -E '^#( |$)' "$0" | sed 's/^# \{0,1\}//'
    exit 0
    ;;
  deploy|demo|check|ops) ;;
  *) die "未知模式：$MODE（可用：deploy / demo / check / ops / help）" ;;
esac

check_php

# ============================================================================
#  check 模式：只读健康检查
# ============================================================================
if [ "$MODE" = "check" ]; then
  log "环境检查"
  "$PHP_BIN" -v | head -1
  "$PHP_BIN" artisan --version
  echo
  log "六个产品 SQLite 库 + 门户兼容库"
  for f in erp pm shop mes hr ec portal; do
    p="database/${f}.sqlite"
    if [ -f "$p" ]; then
      printf '  %-14s %8s B  %s\n' "$p" "$(stat -c%s "$p")" "$([ -r "$p" ] && echo readable || echo NOT-READABLE)"
    else
      printf '  %-14s %s\n' "$p" "缺失"
    fi
  done
  echo
  log "各库表数"
  for c in "${PRODUCTS[@]}"; do
    n=$("$PHP_BIN" artisan tinker --execute="echo \Illuminate\Support\Facades\DB::connection('$c')->getSchemaBuilder()->getTableListing() ? count(\Illuminate\Support\Facades\DB::connection('$c')->getSchemaBuilder()->getTableListing()) : 0;" 2>/dev/null || echo '?')
    printf '  %-6s %s\n' "$c" "$n"
  done
  echo
  log "路由总数"
  "$PHP_BIN" artisan route:list --json --except-vendor 2>/dev/null | "$PHP_BIN" -r '$j=json_decode(stream_get_contents(STDIN),true); echo count($j);' || warn "route:list 失败"
  echo

  log "演示账号角色绑定巡检（无角色的启用账号会在此暴露）"
  "$PHP_BIN" artisan demo:role:audit || warn "存在未绑定角色的演示账号，请按规划书 §12.15 补齐"
  echo
  log "门户与六产品登录页可达性（https ${APP_HTTPS_PORT}）"
  for u in / /about /erp/login /pm/login /shop/login /mes/login /hr/login /ec/login; do
    code=$(curl -sk -o /dev/null -w '%{http_code}' -m 8 "https://127.0.0.1:${APP_HTTPS_PORT}${u}" || echo 'ERR')
    printf '  %-14s %s\n' "$u" "$code"
  done
  # 80 端口只做跳转，验一下 301 与 Location 是否指向 https
  printf '  %-14s %s\n' "http→https" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -m 8 "http://127.0.0.1:${APP_HTTP_PORT}/" || echo 'ERR')"
  echo

  log "端口与 SELinux"
  printf '  %-14s %s\n' "SELinux" "$(getenforce 2>/dev/null || echo '未启用')"
  if command -v semanage >/dev/null 2>&1; then
    for p in "$APP_HTTP_PORT" "$APP_HTTPS_PORT"; do
      if semanage port -l 2>/dev/null | awk '$1=="http_port_t"{print}' | sed 's/tcp//' | grep -qw "$p"; then
        printf '  %-14s %s\n' "${p}/tcp" "SELinux http_port_t 已放行"
      else
        printf '  %-14s %s\n' "${p}/tcp" "SELinux 未放行（semanage port -a -t http_port_t -p tcp ${p}）"
      fi
    done
  fi
  if command -v firewall-cmd >/dev/null 2>&1 && systemctl is-active --quiet firewalld; then
    for p in "$APP_HTTP_PORT" "$APP_HTTPS_PORT"; do
      if firewall-cmd --query-port="${p}/tcp" >/dev/null 2>&1; then
        printf '  %-14s %s\n' "firewalld" "已放行 ${p}/tcp"
      else
        printf '  %-14s %s\n' "firewalld" "未放行（firewall-cmd --permanent --add-port=${p}/tcp && firewall-cmd --reload）"
      fi
    done
  else
    printf '  %-14s %s\n' "firewalld" "未运行"
  fi
  echo

  # ---- HTTPS 证书：主体/签发者/到期/是否由内网 CA 签发 ----
  log "HTTPS 证书"
  CERT_PATH="$(awk '/^[[:space:]]*ssl_certificate[[:space:]]/{print $2; exit}' /etc/nginx/conf.d/demo-website.conf 2>/dev/null | tr -d ';')"
  [ -n "$CERT_PATH" ] || CERT_PATH="/etc/pki/tls/certs/demo-website.crt"
  if [ -f "$CERT_PATH" ]; then
    printf '  %-14s %s\n' "证书文件" "$CERT_PATH"
    printf '  %-14s %s\n' "主体" "$(openssl x509 -in "$CERT_PATH" -noout -subject 2>/dev/null | sed 's/subject=//')"
    printf '  %-14s %s\n' "签发者" "$(openssl x509 -in "$CERT_PATH" -noout -issuer 2>/dev/null | sed 's/issuer=//')"
    printf '  %-14s %s\n' "到期" "$(openssl x509 -in "$CERT_PATH" -noout -enddate 2>/dev/null | sed 's/notAfter=//')"
    if [ -f /etc/pki/demo-website/ca.crt ]; then
      printf '  %-14s %s\n' "链校验" "$(openssl verify -CAfile /etc/pki/demo-website/ca.crt "$CERT_PATH" 2>&1 | tail -1)"
      printf '  %-14s %s\n' "CA 下载" "https://127.0.0.1/ca.crt（客户端装到受信任根）"
    fi
  else
    printf '  %-14s %s\n' "证书" "未找到（$CERT_PATH）"
  fi
  echo

  # ---- 配置核对：.env 读不到会让整站 500，且 app.url 回落 localhost ----
  log "配置核对"
  # 必须以 web 用户身份实测：root 永远能读，root 视角看不出 FPM 读不到 .env 导致的整站 500
  if su -s /bin/sh "$WEB_USER" -c "test -r .env" 2>/dev/null; then
    printf '  %-14s %s\n' ".env 可读" "是（$WEB_USER）"
  else
    printf '  %-14s %s\n' ".env 可读" "否 → chown root:$WEB_GROUP .env && chmod 640 .env"
  fi
  printf '  %-14s %s\n' "APP_URL" "$(awk -F= '/^APP_URL=/{print $2}' .env 2>/dev/null)"
  printf '  %-14s %s\n' "config app.url" "$("$PHP_BIN" artisan tinker --execute='echo config("app.url");' 2>/dev/null | tail -1)"
  echo

  # ---- 运维自检：自动化脚本是否就位（一条命令看全） ----
  log "自动化脚本清单"
  for f in deploy/deploy.sh deploy/install-openeuler.sh deploy/openeuler/nginx-demo-website.conf \
           deploy/openeuler/php-fpm-demo-website.conf deploy/systemd/demo-website-queue.service \
           deploy/systemd/README.md deploy/cron/demo-website.cron; do
    printf '  %-46s %s\n' "$f" "$([ -f "$f" ] && echo 存在 || echo 缺失)"
  done
  echo

  log "定时任务（routes/console.php）"
  "$PHP_BIN" artisan schedule:list 2>/dev/null || warn "schedule:list 失败"
  printf '  cron 入口 %s\n' "$([ -f /etc/cron.d/demo-website ] && echo '/etc/cron.d/demo-website 已安装' || echo '未安装（deploy.sh ops）')"
  printf '  crond     %s\n' "$(systemctl is-active crond 2>/dev/null || systemctl is-active cron 2>/dev/null || echo unknown)"
  echo

  log "队列"
  printf '  %-12s %s\n' "驱动" "$("$PHP_BIN" artisan tinker --execute='echo config("queue.default");' 2>/dev/null | tr -d '\n')"
  Q_STATE="$(systemctl is-active demo-website-queue 2>/dev/null)"
  case "$Q_STATE" in
    active)     Q_STATE="active（运行中）" ;;
    activating) Q_STATE="activating（启动中，稍后再看一次）" ;;
    failed)     Q_STATE="failed（journalctl -u demo-website-queue -n 50）" ;;
    "")         Q_STATE="未安装（deploy.sh ops）" ;;
  esac
  printf '  %-12s %s\n' "worker" "$Q_STATE"
  printf '  %-12s %s\n' "待处理任务" "$("$PHP_BIN" artisan tinker --execute='echo \Illuminate\Support\Facades\DB::connection("erp")->table("jobs")->count();' 2>/dev/null | tr -dc '0-9')"
  echo

  log "磁盘与备份"
  df -h "$APP_DIR" | tail -1
  printf '  最近备份：%s\n' "$(ls -1dt storage/app/backups/*/ 2>/dev/null | head -1 || echo 无)"
  printf '  备份份数：%s\n' "$(ls -1d storage/app/backups/*/ 2>/dev/null | wc -l)"
  echo

  log "库存报警报告"
  if [ -f storage/app/alerts/stock-latest.json ]; then
    "$PHP_BIN" -r '$j=json_decode(file_get_contents("storage/app/alerts/stock-latest.json"),true); printf("  生成时间 %s · 共 %d 项（断货 %d / 低于安全库存 %d / 超储 %d）\n", $j["generated_at"] ?? "-", $j["total"] ?? 0, $j["shortage"] ?? 0, $j["below_safety"] ?? 0, $j["over_stock"] ?? 0);'
  else
    warn "还没有库存报警报告（php artisan stock:alert）"
  fi
  echo

  log "演示基线快照（demo:reset 依赖）"
  for c in "${PRODUCTS[@]}"; do
    f="storage/app/demo-baseline/${c}.sqlite"
    printf '  %-34s %s\n' "$f" "$([ -s "$f" ] && echo "$(stat -c%s "$f") B" || echo 缺失)"
  done
  echo
  exit 0
fi

# ============================================================================
#  ops 模式：只装/刷新运维单元（队列 systemd + cron 定时任务），不动数据库
# ============================================================================
install_ops() {
  local root_hint="需要 root 权限"
  if [ "$(id -u)" -ne 0 ] && [ -z "$SUDO" ]; then
    warn "非 root 运行，跳过系统单元安装（$root_hint）"
    return 0
  fi

  if [ -f deploy/systemd/demo-website-queue.service ]; then
    sed "s#/var/www/demo-website#${APP_DIR}#g" deploy/systemd/demo-website-queue.service \
      | $SUDO tee /etc/systemd/system/demo-website-queue.service >/dev/null
    $SUDO systemctl daemon-reload
    $SUDO systemctl enable demo-website-queue >/dev/null 2>&1 || true
    $SUDO systemctl restart demo-website-queue || warn "队列 worker 重启失败，检查 journalctl -u demo-website-queue"
    ok "队列单元已安装并启动（demo-website-queue）"
  else
    warn "缺少 deploy/systemd/demo-website-queue.service"
  fi

  if [ -f deploy/cron/demo-website.cron ]; then
    sed "s#/var/www/demo-website#${APP_DIR}#g" deploy/cron/demo-website.cron \
      | $SUDO tee /etc/cron.d/demo-website >/dev/null
    $SUDO chmod 644 /etc/cron.d/demo-website
    $SUDO systemctl enable crond >/dev/null 2>&1 || $SUDO systemctl enable cron >/dev/null 2>&1 || true
    $SUDO systemctl restart crond 2>/dev/null || $SUDO systemctl restart cron 2>/dev/null || warn "crond 重启失败"
    ok "定时任务已安装（/etc/cron.d/demo-website，每分钟 schedule:run）"
  else
    warn "缺少 deploy/cron/demo-website.cron"
  fi

  ok "运维单元自检：$(systemctl is-active demo-website-queue 2>/dev/null || echo '?') / crond $(systemctl is-active crond 2>/dev/null || echo '?')"
}

if [ "$MODE" = "ops" ]; then
  install_ops
  exit 0
fi

# ============================================================================
#  正式部署
# ============================================================================
[ -f .env ] || die "缺少 .env —— 先执行： cp deploy/env.production.example .env && php artisan key:generate"

if grep -q '^APP_ENV=local' .env; then
  warn "当前 .env 是 APP_ENV=local，生产环境请改为 production 且 APP_DEBUG=false"
fi
if grep -q '^APP_DEBUG=true' .env; then
  warn "APP_DEBUG=true 在公网会暴露路径与 SQL，上线前务必改 false"
fi

# ---- 1. 依赖 ----
log "安装 Composer 依赖（--no-dev，生产优化）"
"$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction --no-progress

# ---- 2. 迁移（五产品 + 门户兼容库清理旧线索表）----
log "迁移 portal 兼容库（清理旧版线索表，app/Core/Database/Migrations）"
"$PHP_BIN" artisan migrate \
  --database=portal \
  --path="app/Core/Database/Migrations" \
  --force --no-interaction

for p in "${PRODUCTS[@]}"; do
  log "迁移 ${p} 库（app/Modules/${TITLE[$p]}/Database/Migrations）"
  "$PHP_BIN" artisan migrate \
    --database="$p" \
    --path="app/Modules/${TITLE[$p]}/Database/Migrations" \
    --force --no-interaction
done

# ---- 3. 种子（幂等保护：库已初始化则跳过，避免重复跑撞 UNIQUE）----
for p in "${PRODUCTS[@]}"; do
  cnt=$("$PHP_BIN" artisan tinker --execute="echo \App\Modules\\${TITLE[$p]}\Models\User::query()->count();" 2>/dev/null | tr -dc '0-9')
  if [ -z "$cnt" ] || [ "$cnt" -eq 0 ]; then
    log "种子 ${p}（角色 / 权限 / 演示账号 / 基线数据）"
    "$PHP_BIN" artisan db:seed \
      --class="App\\Modules\\${TITLE[$p]}\\Database\\Seeders\\DatabaseSeeder" \
      --database="$p" --force --no-interaction
  else
    warn "${p} 库已有 ${cnt} 个账号，跳过种子（要重灌先清库；增量数据用单独 seeder 跑）"
  fi
done

# 角色兜底：旧库全量种子被跳过时，岗位角色补丁不会重放；这里幂等重放 ERP 兜底 seeder，
# 按 positions.role_names 补齐漏绑角色，避免演示账号登录后侧栏/工作台 fail-closed。
log "重放 ERP 岗位角色兜底（幂等，不撞唯一键）"
"$PHP_BIN" artisan db:seed \
  --class="App\\Modules\\Erp\\Database\\Seeders\\PositionRoleSeeder" \
  --database=erp --force --no-interaction || warn "ERP 角色兜底重放失败，请手动检查演示账号角色绑定"

# Shop 权限目录/角色授权/岗位状态字典为 updateOrCreate + sync，幂等可重放；
# 旧库全量种子被跳过后，必须补放 RbacSeeder，否则服务器仍保留旧权限码，新门禁会全 403。
log "重放 Shop 权限角色兜底（幂等，更新权限目录/角色授权/岗位状态字典）"
"$PHP_BIN" artisan db:seed \
  --class="App\\Modules\\Shop\\Database\\Seeders\\RbacSeeder" \
  --database=shop --force --no-interaction || warn "Shop RbacSeeder 重放失败，请手动检查演示账号角色绑定"

log "重放 EC 权限、岗位角色与演示账号兜底（幂等，避免旧库新门禁全 403）"
for ecSeeder in PermissionSeeder RoleSeeder OrgDemoSeeder DemoUserSeeder AdapterDemoSeeder; do
  "$PHP_BIN" artisan db:seed \
    --class="App\\Modules\\Ec\\Database\\Seeders\\${ecSeeder}" \
    --database=ec --force --no-interaction || warn "EC ${ecSeeder} 重放失败，请手动检查演示账号角色绑定"
done

if [ "$MODE" = "demo" ]; then
  # Shop 的演示业务数据不在 DatabaseSeeder 里，且非幂等：仅当商品表为空时补灌
  cnt=$("$PHP_BIN" artisan tinker --execute="echo \App\Modules\Shop\Models\Product::count();" 2>/dev/null | tr -dc '0-9')
  if [ -z "$cnt" ] || [ "$cnt" -eq 0 ]; then
    log "补灌 Shop 演示业务数据（商品 / 仓库 / POS 订单 / 应收应付）"
    "$PHP_BIN" artisan db:seed --class="App\\Modules\\Shop\\Database\\Seeders\\DemoDataSeeder" --database=shop --force --no-interaction
    "$PHP_BIN" artisan db:seed --class="App\\Modules\\Shop\\Database\\Seeders\\AiSeeder" --database=shop --force --no-interaction
  else
    warn "Shop 已有 ${cnt} 个商品，跳过演示数据（要重灌请先清库）"
  fi

  ecCnt=$("$PHP_BIN" artisan tinker --execute="echo \Illuminate\Support\Facades\DB::connection('ec')->table('products')->count();" 2>/dev/null | tr -dc '0-9')
  if [ -z "$ecCnt" ] || [ "$ecCnt" -eq 0 ]; then
    log "补灌 EC 演示业务数据（平台店铺、商品 SKU、订单履约、售后、库存、客户财务与同步日志）"
    "$PHP_BIN" artisan db:seed --class="App\\Modules\\Ec\\Database\\Seeders\\DemoDataSeeder" --database=ec --force --no-interaction
  else
    warn "EC 已有 ${ecCnt} 个商品，跳过演示数据（要重灌请先清库）"
  fi
else
  warn "未补灌 Shop / EC 业务数据；需要时执行 ./deploy/deploy.sh demo"
fi

# ---- 3.5 演示基线快照（demo:reset 的复位源）----
# 只补缺失的，绝不覆盖已有基线：已有基线说明这台机器的"出厂状态"已定格，
# 重灌会把手改过的演示数据固化成新基线。
BASELINE_DIR="$APP_DIR/storage/app/demo-baseline"
mkdir -p "$BASELINE_DIR"
baseline_made=0
for c in "${PRODUCTS[@]}"; do
  src="database/${c}.sqlite"
  dst="$BASELINE_DIR/${c}.sqlite"
  if [ -s "$dst" ]; then
    continue
  fi
  if [ -s "$src" ]; then
    cp "$src" "$dst"
    baseline_made=$((baseline_made + 1))
  else
    warn "基线缺失且源库不存在：$src"
  fi
done
if [ "$baseline_made" -gt 0 ]; then
  ok "已生成演示基线快照 ${baseline_made} 个（$BASELINE_DIR）"
else
  ok "演示基线快照齐全（$BASELINE_DIR）"
fi

# ---- 4. 存储与缓存 ----
"$PHP_BIN" artisan storage:link >/dev/null 2>&1 || true

log "重置 spatie 权限缓存（重建库后旧权限快照会让权限页全 403）"
"$PHP_BIN" artisan permission:cache-reset >/dev/null 2>&1 || warn "permission:cache-reset 失败（spatie 未装此命令时忽略）"

log "重建缓存（config / view / event；route 有闭包时跳过）"
"$PHP_BIN" artisan config:clear
"$PHP_BIN" artisan view:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" artisan event:cache
"$PHP_BIN" artisan route:clear
if "$PHP_BIN" artisan route:cache >/dev/null 2>&1; then
  ok "route:cache 已生成"
else
  warn "route:cache 失败（存在闭包路由），保留路由动态解析，功能不受影响"
fi

# ---- 5. 权限 ----
log "设置目录属主与权限"
$SUDO chown -R "$WEB_USER:$WEB_GROUP" "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" "$APP_DIR/database"
# SQLite 是"文件即库"：FPM 进程（组 $WEB_GROUP）必须能写库文件，还要能在 database/ 里建 -journal/-wal，
# 所以目录 770、库文件 660；750/640 会让登录、写业务数据全部报 "attempt to write a readonly database"。
chmod 770 "$APP_DIR/database"
chmod 660 "$APP_DIR"/database/*.sqlite 2>/dev/null || true
chmod g+s "$APP_DIR/database"
# .env 归 root:$WEB_GROUP 640：FPM 要读得到（否则 php artisan / config:cache 读不到 APP_KEY，
# 站点直接 500，且 config('app.url') 回落成 http://localhost）；同时不能让 other 读到密钥。
# 注意 sed -i 改 .env 会把文件重建为 root:root，必须重新 chown/ chmod。
$SUDO chown "root:$WEB_GROUP" "$APP_DIR/.env"
chmod 640 "$APP_DIR/.env"
chmod -R g+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

# openEuler 默认开 SELinux（enforcing）：FPM 读写 SQLite 与 storage 会被 httpd_t 拦成
# "attempt to write a readonly database"，必须把可写目录打上 httpd_sys_rw_content_t。
if command -v getenforce >/dev/null 2>&1 && [ "$(getenforce 2>/dev/null || echo Disabled)" = "Enforcing" ]; then
  log "SELinux 处于 Enforcing，写入上下文 httpd_sys_rw_content_t"
  if command -v semanage >/dev/null 2>&1; then
    $SUDO semanage fcontext -a -t httpd_sys_rw_content_t "$APP_DIR/(storage|bootstrap/cache|database)(/.*)?" 2>/dev/null || true
    $SUDO restorecon -R "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" "$APP_DIR/database" >/dev/null 2>&1 || warn "restorecon 失败，请手动执行（见 deploy/openeuler.md）"
  else
    $SUDO chcon -R -t httpd_sys_rw_content_t "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" "$APP_DIR/database" 2>/dev/null || warn "chcon 失败（缺 policycoreutils-python-utils），可临时 setenforce 0 排查"
  fi
  # Nginx 反代/FPM socket 相关布尔值（幂等）
  $SUDO setsebool -P httpd_can_network_connect 1 2>/dev/null || true
else
  command -v getenforce >/dev/null 2>&1 && warn "SELinux 未启用或为 permissive（$(getenforce 2>/dev/null)），跳过上下文设置"
fi

# ---- 6. 重载服务 ----
log "重载 PHP-FPM 与 Nginx"
$SUDO systemctl reload "$FPM_SERVICE" 2>/dev/null || $SUDO systemctl restart "$FPM_SERVICE" || warn "$FPM_SERVICE reload/restart 失败，请手动检查"
$SUDO systemctl reload nginx 2>/dev/null || $SUDO systemctl restart nginx 2>/dev/null || warn "nginx reload 失败，请手动检查配置"

# ---- 7. 运维单元（队列 systemd + cron 定时任务）----
log "安装/刷新运维单元（队列 worker + 定时任务入口）"
install_ops

ok "部署完成 → $("$PHP_BIN" artisan tinker --execute="echo config('app.url');" 2>/dev/null)"
log "自检：./deploy/deploy.sh check"

