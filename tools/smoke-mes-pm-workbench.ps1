$ErrorActionPreference = 'Stop'
$base = 'http://127.0.0.1:8201'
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
        return @{ status = [int]$r.StatusCode; body = $r.Content }
    } catch {
        $resp = $_.Exception.Response
        if ($resp) {
            return @{ status = [int]$resp.StatusCode; body = '' }
        }
        return @{ status = -1; body = '' }
    }
}

function Expect($label, $actual, $expected) {
    $ok = ($actual -eq $expected)
    if (-not $ok) { $script:fail++ }
    Write-Output ("{0,-62} 实际={1,-5} 期望={2,-5} {3}" -f $label, $actual, $expected, ($(if ($ok) { 'OK' } else { 'FAIL' })))
}

function Expect-Contains($label, $body, $needle) {
    $ok = $body.Contains($needle)
    if (-not $ok) { $script:fail++ }
    Write-Output ("{0,-62} {1}" -f $label, ($(if ($ok) { 'OK' } else { 'FAIL' })))
}

function Expect-Greater($label, $actual, $min) {
    $ok = ([double]$actual -gt [double]$min)
    if (-not $ok) { $script:fail++ }
    Write-Output ("{0,-62} 实际={1,-7} 需>{2,-6} {3}" -f $label, $actual, $min, ($(if ($ok) { 'OK' } else { 'FAIL' })))
}

$admin = New-Session 'admin@admin.com'
$pm = New-Session 'zhaoqiang@demo.com'
$operator = New-Session 'liuyang@demo.com'

$adminPage = Access $admin '/mes/workbench/pm'
Expect 'admin 生产经理工作台' $adminPage.status 200
Expect-Greater 'admin 页面长度' $adminPage.body.Length 30000
foreach ($needle in @(
    '生产经理 · 决策视图', '计划达成率', '交期风险', '一次合格率', '异常闭环率',
    '近 14 天计划 vs 实际', 'pmTrend', '停机原因 Pareto', 'pmDowntime',
    '缺陷 Top5', '今日行动', '重点工单', 'assets/mes/workbench-pm.css'
)) {
    Expect-Contains "admin 页面包含 $needle" $adminPage.body $needle
}

$pmPage = Access $pm '/mes/workbench/pm'
Expect 'production_manager 生产经理工作台' $pmPage.status 200
$planMatch = [regex]::Match($pmPage.body, '(?s)计划达成率.*?pm-kpi-value">\s*([0-9.]+)')
$closureMatch = [regex]::Match($pmPage.body, '(?s)异常闭环率.*?pm-kpi-value">\s*([0-9.]+)')
Expect-Greater 'production_manager 计划达成率 > 0' ($(if ($planMatch.Success) { $planMatch.Groups[1].Value } else { '0' })) 0
Expect-Greater 'production_manager 异常闭环率 > 0' ($(if ($closureMatch.Success) { $closureMatch.Groups[1].Value } else { '0' })) 0

$denied = Access $operator '/mes/workbench/pm'
Expect 'operator 生产经理工作台应 403' $denied.status 403

$css = Access $admin '/assets/mes/workbench-pm.css'
Expect 'workbench-pm.css' $css.status 200
$chart = Access $admin '/assets/mes/vendor/chartjs/chart.umd.min.js'
Expect 'Chart.js 本地资源' $chart.status 200

if ($fail -gt 0) {
    Write-Output ("RESULT: {0} 项失败" -f $fail)
    exit 1
}
Write-Output 'RESULT: all checks passed'
