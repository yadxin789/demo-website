# 队列与定时任务运维说明（openEuler / systemd）

本项目 `QUEUE_CONNECTION=database`，队列 worker 由 systemd 托管，定时任务由 `/etc/cron.d/demo-website` 每分钟敲一次 `schedule:run`。

## 1. 队列 worker：demo-website-queue.service

安装位置：`/etc/systemd/system/demo-website-queue.service`（由 `deploy/install-openeuler.sh` 或 `deploy/deploy.sh ops` 写入）。

```bash
systemctl status demo-website-queue      # 状态
systemctl restart demo-website-queue     # 重启（改 .env 后必须重启）
journalctl -u demo-website-queue -f      # 实时日志
```

- 运行用户 `nginx`（SQLite 库归 nginx:nginx 所有，用 root 跑会写出 root 属主库文件，PHP-FPM 随即写库失败）。
- `MemoryMax=512M`：单 worker 内存超限即被 systemd 重启，避免拖死整机；`Restart=always` + `RestartSec=5`。
- `--max-time=3600`：每小时主动退一次，规避长跑内存碎片。

### 为什么日志走 journald

unit 里是 `StandardOutput=journal`，不是 `append:/…/storage/logs/queue-worker.log`。
在 SELinux Enforcing 的 openEuler 上，systemd（init_t）打开 `/var/www/…/storage/logs` 会被策略拒绝，服务以 `status=209/STDOUT` 无限重启。走 journald 不需要额外 SELinux 放行；需要文件日志时用 `journalctl -u demo-website-queue > /tmp/q.log` 导出。

## 2. 定时任务入口：/etc/cron.d/demo-website

```bash
cat /etc/cron.d/demo-website
cd /var/www/demo-website && php artisan schedule:list    # 看真实调度表
tail -f storage/logs/schedule.log                        # cron 执行日志
```

cron 本身只做一件事：每分钟以 `nginx` 用户执行 `php artisan schedule:run`。真正的任务表在 `routes/console.php`：

| 时间 | 命令 | 作用 |
| --- | --- | --- |
| 每日 02:30 | `backup:database --keep=14 --verify` | 七库一致性快照 + 校验 + 保留 14 天 |
| 每日 03:10 | `demo:reset --force` | 用 `storage/app/demo-baseline` 复位演示数据 |
| 工作日 08:30 | `stock:alert` | 库存报警（ERP 安全库存 + MES 安全库存） |
| 每小时 :05 | `storage:guard` | 磁盘水位守卫（≥85% 清理、≥92% 截断超大日志） |
| 每周一 04:20 | `queue:prune-failed --hours=168` | 清理失败任务 |
| 每周一 09:20 | `demo:role:audit` | 演示账号岗位角色一致性审计 |

## 3. 端口与 SELinux

非标准端口（默认 9090）除了 firewalld 放行，还必须声明为 SELinux 的 `http_port_t`，否则 nginx 启动直接失败：

```bash
semanage port -a -t http_port_t -p tcp 9090
firewall-cmd --permanent --add-port=9090/tcp && firewall-cmd --reload
```

`deploy/install-openeuler.sh` 已内置这两步（幂等）。