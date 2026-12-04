$ErrorActionPreference = 'Stop'
$base = 'http://127.0.0.1:8201'
$s = New-Object Microsoft.PowerShell.Commands.WebRequestSession

function Tok($html) { [regex]::Match($html, 'name="_token" value="([^"]+)"').Groups[1].Value }

# 清理上次残留的验收账号
function Remove-Smoke($sess) {
    $page = Invoke-WebRequest -Uri "$base/mes/system/users" -WebSession $sess -UseBasicParsing
    $m = [regex]::Match($page.Content, '(?s)qa_smoke.*?/mes/system/users/(\d+)/edit')
    if (-not $m.Success) { return $false }
    $id = $m.Groups[1].Value
    Invoke-WebRequest -Uri "$base/mes/system/users/$id" -Method Post -WebSession $sess -UseBasicParsing -Body @{
        _token = (Tok $page.Content); _method = 'DELETE'
    } | Out-Null
    Write-Output "已清理残留验收账号 id=$id"
    return $true
}

$login = Invoke-WebRequest -Uri "$base/mes/login" -WebSession $s -UseBasicParsing
Invoke-WebRequest -Uri "$base/mes/login" -Method Post -WebSession $s -UseBasicParsing -Body @{
    _token = (Tok $login.Content); account = 'admin@admin.com'; password = '123456'
} | Out-Null

foreach ($p in @('/mes/system/departments', '/mes/system/positions', '/mes/system/users', '/mes/system/users/create')) {
    $r = Invoke-WebRequest -Uri "$base$p" -WebSession $s -UseBasicParsing
    $hit = @('部门数', '岗位数', '账号列表', '新增账号') | Where-Object { $r.Content -match $_ }
    Write-Output ("{0,-28} {1} len={2} 关键词={3}" -f $p, $r.StatusCode, $r.Content.Length, ($hit -join '/'))
}

Remove-Smoke $s | Out-Null

# 全站表格分页：脚本可访问，MES 布局已加载
$pagerJs = Invoke-WebRequest -Uri "$base/assets/mes/table-pagination.js" -UseBasicParsing
if ($pagerJs.StatusCode -ne 200 -or $pagerJs.Content -notmatch 'MesTablePagination') {
    throw '表格分页脚本不可访问'
}
$usersPage = Invoke-WebRequest -Uri "$base/mes/system/users" -WebSession $s -UseBasicParsing
if ($usersPage.Content -notmatch 'table-pagination\.js') {
    throw 'MES 布局未加载表格分页脚本'
}
Write-Output '表格分页脚本与布局加载 OK'

# 账号列表：部门/岗位分列、无「调整」列、无内嵌「保存」、演示姓名不带岗位
$usersPage = Invoke-WebRequest -Uri "$base/mes/system/users" -WebSession $s -UseBasicParsing
$uiChecks = @(
    @{ Name = '部门/岗位分列'; Ok = ($usersPage.Content -match '<th>部门</th>' -and $usersPage.Content -match '<th>岗位</th>') },
    @{ Name = '移除调整列'; Ok = ($usersPage.Content -notmatch '>调整<') },
    @{ Name = '移除内嵌保存'; Ok = ($usersPage.Content -notmatch '>保存<') },
    @{ Name = '演示姓名无岗位前缀'; Ok = ($usersPage.Content -notmatch '计划员 周敏|班组长 陈刚|质检员 李婷|设备工程师 王磊') }
)
$bad = $uiChecks | Where-Object { -not $_.Ok }
if ($bad) { throw ('账号列表 UI 检查失败：' + (($bad | ForEach-Object { $_.Name }) -join '、')) }
Write-Output '账号列表 UI 检查：部门/岗位分列、无调整/保存、姓名无岗位前缀 OK'

$active = [int][regex]::Match($usersPage.Content, '(?s)启用中.*?<div class="num">(\d+)</div>').Groups[1].Value
$disabled = [int][regex]::Match($usersPage.Content, '(?s)已停用.*?<div class="num">(\d+)</div>').Groups[1].Value
Write-Output ("账号状态：启用中={0}，已停用={1}" -f $active, $disabled)
if ($disabled -ne 0) { throw '演示账号应全部启用，但仍有停用账号' }

$mismatch = [int](php -r '$p=new PDO("sqlite:E:/demo-website/database/mes.sqlite"); echo $p->query("select count(*) from users where username is null or length(username)=0 or username <> name")->fetchColumn();')
if ($mismatch -ne 0) { throw "仍有 $mismatch 个演示账号的用户名与姓名不一致" }
Write-Output '演示账号用户名=中文姓名 OK'

$adminEmail = [int](php -r '$p=new PDO("sqlite:E:/demo-website/database/mes.sqlite"); echo $p->query("select count(*) from users where email = \"admin@admin.com\"")->fetchColumn();')
$demoEmail = [int](php -r '$p=new PDO("sqlite:E:/demo-website/database/mes.sqlite"); echo $p->query("select count(*) from users where email like \"%@demo.com\"")->fetchColumn();')
if ($adminEmail -ne 1 -or $demoEmail -ne 19) { throw "演示账号邮箱不符合要求：admin=$adminEmail，demo=$demoEmail" }
Write-Output '演示账号邮箱=管理员 admin@admin.com、其余 @demo.com OK'

$create = Invoke-WebRequest -Uri "$base/mes/system/users/create" -WebSession $s -UseBasicParsing
$post = Invoke-WebRequest -Uri "$base/mes/system/users" -Method Post -WebSession $s -UseBasicParsing -Body @{
    _token = (Tok $create.Content)
    name = '测试员'
    username = '测试员'
    email = 'qa_smoke@mes.demo'
    employee_no = 'JG-9001'
    department_id = '3'
    position_id = '4'
    role = 'inspector'
    password = 'Smoke123456'
    status = 'active'
}
Write-Output ("新建后落点 {0}，含 qa_smoke={1}，含 flash 提示={2}" -f $post.BaseResponse.RequestMessage.RequestUri.AbsolutePath, ($post.Content -match 'qa_smoke'), ($post.Content -match '已新增账号'))

$list = Invoke-WebRequest -Uri "$base/mes/system/users" -WebSession $s -UseBasicParsing
Write-Output ("列表页 {0}，含 qa_smoke={1}" -f $list.StatusCode, ($list.Content -match 'qa_smoke'))
if ($list.Content -notmatch '测试员') { throw '列表页未显示中文姓名/用户名' }

# 用户名与姓名相同（中文）可登录
$sName = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$lName = Invoke-WebRequest -Uri "$base/mes/login" -WebSession $sName -UseBasicParsing
Invoke-WebRequest -Uri "$base/mes/login" -Method Post -WebSession $sName -UseBasicParsing -Body @{
    _token = (Tok $lName.Content); account = '测试员'; password = 'Smoke123456'
} | Out-Null
$dashName = Invoke-WebRequest -Uri "$base/mes/dashboard" -WebSession $sName -UseBasicParsing
Write-Output ("中文同名登录 dashboard {0} len={1}" -f $dashName.StatusCode, $dashName.Content.Length)
if ($dashName.StatusCode -ne 200) { throw '用户名等于姓名的中文账号登录失败' }

# 新账号用邮箱登录
$s2 = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$l2 = Invoke-WebRequest -Uri "$base/mes/login" -WebSession $s2 -UseBasicParsing
Invoke-WebRequest -Uri "$base/mes/login" -Method Post -WebSession $s2 -UseBasicParsing -Body @{
    _token = (Tok $l2.Content); account = 'qa_smoke@mes.demo'; password = 'Smoke123456'
} | Out-Null
$dash = Invoke-WebRequest -Uri "$base/mes/dashboard" -WebSession $s2 -UseBasicParsing
Write-Output ("新账号邮箱登录 dashboard {0} len={1}" -f $dash.StatusCode, $dash.Content.Length)

# 编辑页启停 + 停用账号登录提示 + 删除
$m = [regex]::Match($list.Content, '(?s)qa_smoke.*?/mes/system/users/(\d+)/edit')
if (-not $m.Success) { throw '编辑/删除段：未找到 qa_smoke id' }
$id = $m.Groups[1].Value
$edit = Invoke-WebRequest -Uri "$base/mes/system/users/$id/edit" -WebSession $s -UseBasicParsing
Write-Output ("编辑页 {0} len={1}" -f $edit.StatusCode, $edit.Content.Length)

Invoke-WebRequest -Uri "$base/mes/system/users/$id/profile" -Method Post -WebSession $s -UseBasicParsing -Body @{
    _token = (Tok $edit.Content); _method = 'PUT'
    name = '测试员'; username = '测试员'; email = 'qa_smoke@mes.demo'
    employee_no = 'JG-9001'; department_id = '3'; position_id = '4'
    role = 'inspector'; password = ''; status = 'disabled'
} | Out-Null

$sDisabled = New-Object Microsoft.PowerShell.Commands.WebRequestSession
$lDisabled = Invoke-WebRequest -Uri "$base/mes/login" -WebSession $sDisabled -UseBasicParsing
$disabledLogin = Invoke-WebRequest -Uri "$base/mes/login" -Method Post -WebSession $sDisabled -UseBasicParsing -Body @{
    _token = (Tok $lDisabled.Content); account = '测试员'; password = 'Smoke123456'
}
Write-Output ("停用账号登录提示={0}" -f ($disabledLogin.Content -match '请联系管理员激活账户'))
if ($disabledLogin.Content -notmatch '请联系管理员激活账户') { throw '停用账号登录未提示联系管理员激活账户' }

Remove-Smoke $s | Out-Null
$after = Invoke-WebRequest -Uri "$base/mes/system/users" -WebSession $s -UseBasicParsing
Write-Output ("删除后仍有 qa_smoke={0}" -f ($after.Content -match 'qa_smoke'))
if ($after.Content -match 'qa_smoke') { throw '验收账号删除失败' }

$dept = Invoke-WebRequest -Uri "$base/mes/system/departments" -WebSession $s -UseBasicParsing
Invoke-WebRequest -Uri "$base/mes/system/departments" -Method Post -WebSession $s -UseBasicParsing -Body @{
    _token = (Tok $dept.Content); name = '验收临时部门'; parent_id = ''; sort = '99'; status = 'active'
} | Out-Null
$dept2 = Invoke-WebRequest -Uri "$base/mes/system/departments" -WebSession $s -UseBasicParsing
$dm = [regex]::Match($dept2.Content, '(?s)验收临时部门</b>.*?/mes/system/departments/(\d+)')
Write-Output ("部门新增后含临时部门={0}，抓到 id={1}" -f ($dept2.Content -match '验收临时部门'), $dm.Groups[1].Value)
if ($dm.Success) {
    Invoke-WebRequest -Uri "$base/mes/system/departments/$($dm.Groups[1].Value)" -Method Post -WebSession $s -UseBasicParsing -Body @{
        _token = (Tok $dept2.Content); _method = 'DELETE'
    } | Out-Null
    $dept3 = Invoke-WebRequest -Uri "$base/mes/system/departments" -WebSession $s -UseBasicParsing
    Write-Output ("部门删除后仍有临时部门={0}" -f ($dept3.Content -match '验收临时部门'))
}
