# 内网 HTTPS：自建 CA + 签发 192.168.2.102 证书

浏览器对内网 IP 站点告警，根因不是"没有证书"，而是"证书签发者不在客户端的受信任根里"。
所以做法是：服务器上自建一个内网 CA，用这个 CA 给站点签证书，客户端只需装一次 **CA 根证书**，
之后同 CA 签发的一切内网服务（以后加 192.168.2.103、加域名）都不再告警。

## 1. 服务器侧（自动，无需手工）

`deploy/install-openeuler.sh` 幂等完成：

| 产物 | 路径 | 说明 |
| --- | --- | --- |
| 内网 CA 证书（公钥） | `/etc/pki/demo-website/ca.crt` | 可以公开，要发给所有客户端 |
| 内网 CA 私钥 | `/etc/pki/demo-website/ca.key` | **只留服务器**，600，绝不入库/外发 |
| 站点证书 | `/etc/pki/tls/certs/demo-website.crt` | 由内网 CA 签发，SAN=IP:192.168.2.102 + DNS 192.168.2.102/dedao-erp |
| 站点私钥 | `/etc/pki/tls/private/demo-website.key` | 600 |
| 客户端下载入口 | `https://192.168.2.102/ca.crt` | nginx `location = /ca.crt`，attachment 下载 |

参数（也可不改，用默认）：`APP_HOST`（证书 CN/SAN，默认 192.168.2.102）、`PKI_DIR`、`CA_CERT`、`CA_KEY`、`TLS_DAYS`（默认 825）。

有效性：CA 10 年；站点证书 825 天。续签时删掉 `demo-website.crt` 再跑一次脚本即可（CA 不动，客户端无需重装）。

自检命令：

```bash
openssl verify -CAfile /etc/pki/demo-website/ca.crt /etc/pki/tls/certs/demo-website.crt
openssl x509 -in /etc/pki/tls/certs/demo-website.crt -noout -subject -issuer -enddate -ext subjectAltName
```

## 2. 客户端装 CA（每台机器一次）

### Windows（Chrome / Edge / IE 共用系统证书库）

1. 浏览器打开 `https://192.168.2.102/ca.crt` 下载（此时仍会提示不安全，选"继续访问"）；
2. 双击 `demo-website-ca.crt` → 安装证书 → **本地计算机**（需管理员）或"当前用户" →
   "将所有的证书都放入下列存储" → **受信任的根证书颁发机构** → 完成；
3. 关掉并重开浏览器。

管理员命令行等价做法：

```powershell
certutil -addstore -f Root .\demo-website-ca.crt          # 本机所有用户（需管理员）
certutil -user -addstore -f Root .\demo-website-ca.crt    # 仅当前用户（会弹确认框）
```

### macOS

```bash
sudo security add-trusted-cert -d -r trustRoot \
  -k /Library/Keychains/System.keychain ./demo-website-ca.crt
```

### Linux（curl / Chrome）

```bash
sudo cp demo-website-ca.crt /etc/pki/ca-trust/source/anchors/
sudo update-ca-trust            # Debian/Ubuntu: cp 到 /usr/local/share/ca-certificates/ && sudo update-ca-certificates
```

### Android / iOS（手机上访问演示站时）

- Android：设置 → 安全 → 加密与凭据 → 安装证书 → CA 证书（需先把 .crt 传到手机）。
- iOS：把 .crt 用 AirDrop/邮件发到手机 → 安装描述文件 → 设置 → 通用 → 关于本机 →
  证书信任设置 → 为 "demo-website Internal CA" 打开完全信任。

## 3. 常见问题

- **装完还告警**：确认装的是"受信任的根证书颁发机构"，不是"个人"；确认装的是 `ca.crt` 而不是站点证书
  `demo-website.crt`（后者是叶子证书，装它没用）；浏览器要完全退出重开。
- **另一台服务器也报错**：用同一把 CA 再签一张（改 `APP_HOST` 再跑脚本），客户端不用再装。
- **换正式域名后**：申请公网证书替换 `ssl_certificate` / `ssl_certificate_key` 即可，配置与 CA 互不影响；
  届时可以删掉客户端的这个内网 CA。
