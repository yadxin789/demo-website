param([string]$Base = 'http://127.0.0.1:8201')

$ErrorActionPreference = 'Stop'
$script:pass = 0
$script:fail = 0

function Check([string]$name, [bool]$ok, [string]$actual) {
    if ($ok) {
        $script:pass++
        Write-Host ("{0,-44} OK   {1}" -f $name, $actual)
    } else {
        $script:fail++
        Write-Host ("{0,-44} FAIL {1}" -f $name, $actual)
    }
}

function Login([string]$account) {
    $session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $page = Invoke-WebRequest "$Base/mes/login" -WebSession $session -UseBasicParsing
    $token = [regex]::Match($page.Content, 'name="_token" value="([^"]+)"').Groups[1].Value
    $resp = Invoke-WebRequest "$Base/mes/login" -Method Post -WebSession $session `
        -Body @{ _token = $token; account = $account; password = '123456' } `
        -MaximumRedirection 5 -SkipHttpErrorCheck
    return @{ Session = $session; Response = $resp }
}

function Get-Page($session, [string]$path) {
    return Invoke-WebRequest "$Base$path" -WebSession $session -MaximumRedirection 0 -SkipHttpErrorCheck
}

# 15 角色默认落点；账号统一用邮箱，避免中文用户名变更影响冒烟
$expected = [ordered]@{
    'pm'   = @('/mes/workbench/pm', 'zhaoqiang@demo.com')
    'plan' = @('/mes/workbench/plan', 'zhoumin@demo.com')
    'mc'   = @('/mes/workbench/material', 'sunqian@demo.com')
    'lead' = @('/mes/workbench/leader', 'chengang@demo.com')
    'op1'  = @('/mes/my-tasks', 'liuyang@demo.com')
    'wh'   = @('/mes/workbench/warehouse', 'wugang@demo.com')
    'pe'   = @('/mes/workbench/engineering', 'linfeng@demo.com')
    'me'   = @('/mes/workbench/equipment', 'wanglei@demo.com')
    'mt'   = @('/mes/workbench/maintenance', 'zhengkai@demo.com')
    'qm'   = @('/mes/workbench/quality', 'gaoya@demo.com')
    'qe'   = @('/mes/workbench/quality', 'xulei@demo.com')
    'oqc'  = @('/mes/workbench/inspection', 'maxiao@demo.com')
    'dcc'  = @('/mes/workbench/document', 'xuwen@demo.com')
    'cal'  = @('/mes/workbench/calibration', 'fanning@demo.com')
}

$sessions = @{}
foreach ($account in $expected.Keys) {
    $path = $expected[$account][0]
    $login = Login $expected[$account][1]
    $sessions[$account] = $login.Session
    $final = $login.Response.BaseResponse.RequestMessage.RequestUri.AbsolutePath
    Check "$account 默认落点" ($login.Response.StatusCode -eq 200 -and $final -eq $path) "status=$($login.Response.StatusCode) path=$final"
}

# 跨范围：班组长范围是深圳一厂一号车间/SMT 线；按工作中心动态取一张范围内、一张范围外工单
$woInId = (& php -r '$p=new PDO("sqlite:E:/demo-website/database/mes.sqlite"); echo $p->query("select wo.id from work_orders wo join work_order_operations o on o.work_order_id=wo.id where o.work_center_id=1 and wo.factory_id=1 order by wo.id limit 1")->fetchColumn();').Trim()
$woOutId = (& php -r '$p=new PDO("sqlite:E:/demo-website/database/mes.sqlite"); echo $p->query("select id from work_orders where factory_id<>1 order by id limit 1")->fetchColumn();').Trim()
Check '动态找到班组长范围内工单' ($woInId -ne '') "id=$woInId"
Check '动态找到班组长范围外工单' ($woOutId -ne '') "id=$woOutId"
$woIn = Get-Page $sessions['lead'] "/mes/work-orders/$woInId"
$woOut = Get-Page $sessions['lead'] "/mes/work-orders/$woOutId"
Check "班组长本范围工单 $woInId" ($woIn.StatusCode -eq 200) "status=$($woIn.StatusCode)"
Check "班组长跨范围工单 $woOutId 被拒" ($woOut.StatusCode -eq 403) "status=$($woOut.StatusCode)"

# 多角色：班组长同时具备 operator，可打开我的任务
$myTasks = Get-Page $sessions['lead'] '/mes/my-tasks'
Check '班组长多角色进入我的任务' ($myTasks.StatusCode -eq 200) "status=$($myTasks.StatusCode)"

# 代理：管理员能看到代理记录
$admin = Login 'admin@admin.com'
$delegations = Get-Page $admin.Session '/mes/system/delegations'
Check '管理员代理管理页' ($delegations.StatusCode -eq 200 -and $delegations.Content.Contains('代理记录')) "status=$($delegations.StatusCode)"

# 菜单/顶栏：班组长页面显示多角色标记
$leadPage = Get-Page $sessions['lead'] '/mes/workbench/leader'
Check '顶栏显示多角色标记' ($leadPage.Content.Contains('+1 角色')) "found=$($leadPage.Content.Contains('+1 角色'))"

# 菜单上限：操作员 ≤6，其他角色 ≤20
$op1Page = Get-Page $sessions['op1'] '/mes/my-tasks'
$op1Nav = [regex]::Match($op1Page.Content, '(?s)<nav class="mes-nav">(.*?)</nav>').Groups[1].Value
$op1Count = ([regex]::Matches($op1Nav, '<a class=')).Count
Check '操作员菜单不超过 6 项' ($op1Count -le 6) "count=$op1Count"

$adminNavPage = Get-Page $admin.Session '/mes/system/users'
$adminNav = [regex]::Match($adminNavPage.Content, '(?s)<nav class="mes-nav">(.*?)</nav>').Groups[1].Value
$adminCount = ([regex]::Matches($adminNav, '<a class=')).Count
Check '管理员菜单不超过 20 项' ($adminCount -le 20) "count=$adminCount"

Write-Host ''
if ($script:fail -eq 0) {
    Write-Host "Sprint 1.5 冒烟全部通过（$script:pass 项）"
    exit 0
}

Write-Host "Sprint 1.5 冒烟失败 $script:fail 项 / 共 $($script:pass + $script:fail) 项"
exit 1
