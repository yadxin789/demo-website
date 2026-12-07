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

$admin = New-Session 'admin@admin.com'

$workspaces = @(
    @{ key = 'plan';        title = '计划工作台';   table = '重点工单' },
    @{ key = 'material';    title = '物控工作台';   table = '待发料清单' },
    @{ key = 'leader';      title = '班组长工作台'; table = '待派工/在制工序' },
    @{ key = 'warehouse';   title = '仓管工作台';   table = '今日仓库作业' },
    @{ key = 'engineering'; title = '工艺工作台';   table = '待处理 ECN' },
    @{ key = 'equipment';   title = '设备工作台';   table = '异常设备清单' },
    @{ key = 'maintenance'; title = '维修工作台';   table = '待接单/维修中工单' },
    @{ key = 'quality';     title = '质量工作台';   table = '质量待处理清单' },
    @{ key = 'inspection';  title = '检验工作台';   table = '待判定检验单' },
    @{ key = 'document';    title = '文控工作台';   table = '待审批/待阅读文档' },
    @{ key = 'calibration'; title = '计量工作台';   table = '量具校准清单' }
)

foreach ($ws in $workspaces) {
    $page = Access $admin "/mes/workbench/$($ws.key)"
    Expect "$($ws.title) HTTP" $page.status 200
    foreach ($needle in @(
        $ws.title, $ws.table, 'rw-page', 'rw-kpi-grid', 'rw-actions', '今日行动',
        '这张图怎么看', 'id="roleTrend"', 'assets/mes/workbench-role.css',
        'assets/mes/vendor/chartjs/chart.umd.min.js'
    )) {
        Expect-Contains "$($ws.title) 包含 $needle" $page.body $needle
    }
    $hasError = $page.body.Contains('Whoops') -or $page.body.Contains('SQLSTATE')
    Expect "$($ws.title) 无异常页" $hasError $false

    if ($ws.key -eq 'maintenance') {
        $rowLinks = ([regex]::Matches($page.body, 'class="rw-order-link"')).Count
        Expect '维修工作台 表格有维修工单' ($rowLinks -gt 0) $true
    }
}

$css = Access $admin '/assets/mes/workbench-role.css'
Expect 'workbench-role.css' $css.status 200
$chart = Access $admin '/assets/mes/vendor/chartjs/chart.umd.min.js'
Expect 'Chart.js 本地资源' $chart.status 200

if ($fail -gt 0) {
    Write-Output ("RESULT: {0} 项失败" -f $fail)
    exit 1
}
Write-Output 'RESULT: all checks passed'
