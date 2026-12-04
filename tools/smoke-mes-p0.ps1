$ErrorActionPreference = 'Stop'
$base = 'http://127.0.0.1:8201'
$db = 'E:\demo-website\database\mes.sqlite'
$fail = 0

function Tok($html) { [regex]::Match($html, 'name="_token" value="([^"]+)"').Groups[1].Value }

function New-Session($account, $password = '123456') {
    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $login = Invoke-WebRequest -Uri "$base/mes/login" -WebSession $s -UseBasicParsing
    Invoke-WebRequest -Uri "$base/mes/login" -Method Post -WebSession $s -UseBasicParsing -Body @{
        _token = (Tok $login.Content); account = $account; password = $password
    } | Out-Null
    return $s
}

function Access($sess, $path) {
    try {
        $r = Invoke-WebRequest -Uri "$base$path" -WebSession $sess -UseBasicParsing -MaximumRedirection 0
        return @{ status = [int]$r.StatusCode; location = ''; body = $r.Content }
    } catch {
        $resp = $_.Exception.Response
        if ($resp) {
            $loc = ''
            try { $loc = [string]$resp.Headers.Location } catch {}
            return @{ status = [int]$resp.StatusCode; location = $loc; body = '' }
        }
        return @{ status = -1; location = ''; body = '' }
    }
}

function Expect($label, $actual, $expected) {
    $ok = ($actual -eq $expected)
    if (-not $ok) { $script:fail++ }
    Write-Output ("{0,-58} 实际={1,-4} 期望={2,-4} {3}" -f $label, $actual, $expected, ($(if ($ok) { 'OK' } else { 'FAIL' })))
}

function Denied($label, $sess, $path) {
    $r = Access $sess $path
    $ok = ($r.status -eq 302 -and $r.location -match '/mes/dashboard')
    if (-not $ok) { $script:fail++ }
    Write-Output ("{0,-58} status={1} loc={2} {3}" -f $label, $r.status, $r.location, ($(if ($ok) { 'DENIED-OK' } else { 'FAIL' })))
}

$admin = New-Session 'admin'
Expect 'admin 系统用户页' (Access $admin '/mes/system/users').status 200
Denied 'admin 工单页（业务前台应清零）' $admin '/mes/work-orders'
Denied 'admin 检验单页（业务前台应清零）' $admin '/mes/quality/inspections'

$op = New-Session 'op1'
Expect 'operator 我的任务' (Access $op '/mes/my-tasks').status 200
Denied 'operator 工单页（无 work-order.view）' $op '/mes/work-orders'
Denied 'operator 主数据页（无 master.view）' $op '/mes/master/materials'
Denied 'operator 新建账号页' $op '/mes/system/users/create'

$insp = New-Session 'oqc'
Expect 'OQC 检验员 检验单列表' (Access $insp '/mes/quality/inspections').status 200
Expect 'OQC 检验员 MRB 列表（只读）' (Access $insp '/mes/quality/mrb').status 200
Denied 'OQC 检验员 建账号页' $insp '/mes/system/users/create'

$qe = New-Session 'qe'
Expect 'QE 检验单列表' (Access $qe '/mes/quality/inspections').status 200
Denied 'QE 主数据页（无 master.view）' $qe '/mes/master/materials'
Denied 'QE 用户管理' $qe '/mes/system/users'

$pe = New-Session 'pe'
Expect 'PE 新建 ECN 页' (Access $pe '/mes/master/ecns/create').status 200
Denied 'PE 用户管理' $pe '/mes/system/users'

$leader = New-Session 'lead'
Denied '班组长 新建 ECN 页' $leader '/mes/master/ecns/create'

$planner = New-Session 'plan'
Expect '计划员 主数据页（只读）' (Access $planner '/mes/master/materials').status 200

# 视图权限越权写：计划员只有 master.view，PUT 物料必须被拒绝且数据不变
$before = (php -r '$p=new PDO("sqlite:E:/demo-website/database/mes.sqlite"); echo $p->query("select name from materials where id=1")->fetchColumn();')
$mats = Invoke-WebRequest -Uri "$base/mes/master/materials" -WebSession $planner -UseBasicParsing
try {
    Invoke-WebRequest -Uri "$base/mes/master/materials/1" -Method Post -WebSession $planner -UseBasicParsing -MaximumRedirection 0 -Body @{
        _token = (Tok $mats.Content); _method = 'PUT'; code = 'MJ-FG-001'; name = 'HACKED-BY-VIEW-ONLY'; unit = '台'; status = 'active'
    } | Out-Null
    $writeStatus = 200
} catch {
    $writeStatus = [int]$_.Exception.Response.StatusCode
}
$after = (php -r '$p=new PDO("sqlite:E:/demo-website/database/mes.sqlite"); echo $p->query("select name from materials where id=1")->fetchColumn();')
Expect '计划员越权 PUT 物料（应被拒）' $writeStatus 302
Expect '物料名称未被越权修改' ([int]($after -eq $before)) 1

$dcc = New-Session 'dcc'
Expect 'DCC 文档列表' (Access $dcc '/mes/documents').status 200

# 旧账号 qc / eq 已停用
$old = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$l = Invoke-WebRequest -Uri "$base/mes/login" -WebSession $old -UseBasicParsing
$r = Invoke-WebRequest -Uri "$base/mes/login" -Method Post -WebSession $old -UseBasicParsing -Body @{
    _token = (Tok $l.Content); account = 'qc'; password = '123456'
}
Expect '旧账号 qc 登录被拒' ([int]($r.Content -match '账号或密码')) 1

Write-Output ""
if ($fail -eq 0) { Write-Output 'P0 权限冒烟全部通过' } else { Write-Output "P0 权限冒烟失败 $fail 项"; exit 1 }
