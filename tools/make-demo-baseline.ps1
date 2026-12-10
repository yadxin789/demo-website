# 生成"演示数据基线快照"（S23）
#
# 用法：pwwsh tools\make-demo-baseline.ps1
# 产物：database\demo-baseline\{erp,pm,shop,mes,hr,ec}.sqlite —— 空库 → 全量迁移 → 种子，
#       与线上每日零点复位所用文件完全同源。portal 库不生成（官网线索要保留）。
# 注意：本脚本不会碰 database\{erp,pm,...}.sqlite 现有库，只写 demo-baseline 子目录。

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$php = 'C:\tools\php83\php.exe'
$outDir = Join-Path $root 'database\demo-baseline'

$targets = @(
    @{ Code = 'erp';  Path = 'app/Modules/Erp/Database/Migrations';  Seeder = 'App\Modules\Erp\Database\Seeders\DatabaseSeeder';  Extra = @() },
    @{ Code = 'pm';   Path = 'app/Modules/Pm/Database/Migrations';   Seeder = 'App\Modules\Pm\Database\Seeders\DatabaseSeeder';   Extra = @() },
    @{ Code = 'shop'; Path = 'app/Modules/Shop/Database/Migrations'; Seeder = 'App\Modules\Shop\Database\Seeders\DatabaseSeeder'; Extra = @('App\Modules\Shop\Database\Seeders\DemoDataSeeder', 'App\Modules\Shop\Database\Seeders\AiSeeder') },
    @{ Code = 'mes';  Path = 'app/Modules/Mes/Database/Migrations';  Seeder = 'App\Modules\Mes\Database\Seeders\DatabaseSeeder';  Extra = @() },
    @{ Code = 'hr';   Path = 'app/Modules/Hr/Database/Migrations';   Seeder = 'App\Modules\Hr\Database\Seeders\DatabaseSeeder';   Extra = @() },
    @{ Code = 'ec';   Path = 'app/Modules/Ec/Database/Migrations';   Seeder = 'App\Modules\Ec\Database\Seeders\DatabaseSeeder';   Extra = @() }
)

New-Item -ItemType Directory -Path $outDir -Force | Out-Null

function Say([string]$m) { Write-Host ("[baseline] " + $m) -ForegroundColor Cyan }

foreach ($t in $targets) {
    $rel = 'demo-baseline/' + $t.Code + '.sqlite'
    $file = Join-Path $outDir ($t.Code + '.sqlite')

    $envKey = ($t.Code.ToUpper()) + '_DB_DATABASE'
    Set-Item -Path ("env:" + $envKey) -Value $rel

    if (Test-Path -LiteralPath $file) { Remove-Item -LiteralPath $file -Force }

    Say ("迁移 " + $t.Code)
    $o = & $php artisan migrate --database=$($t.Code) --path=$($t.Path) --force --no-interaction 2>&1
    if ($LASTEXITCODE -ne 0) { throw ($t.Code + ' 迁移失败: ' + ($o | Select-Object -Last 5 | Out-String)) }

    Say ("种子 " + $t.Code)
    $o = & $php artisan db:seed --class=$($t.Seeder) --database=$($t.Code) --force --no-interaction 2>&1
    if ($LASTEXITCODE -ne 0) { throw ($t.Code + ' 种子失败: ' + ($o | Select-Object -Last 5 | Out-String)) }

    foreach ($cls in $t.Extra) {
        Say ("补灌 " + $cls)
        $o = & $php artisan db:seed --class=$cls --database=$($t.Code) --force --no-interaction 2>&1
        if ($LASTEXITCODE -ne 0) { throw ($cls + ' 失败: ' + ($o | Select-Object -Last 5 | Out-String)) }
    }

    if (! (Test-Path -LiteralPath $file)) { throw ($t.Code + ' 基线文件未生成') }
    $size = (Get-Item -LiteralPath $file).Length
    if ($size -lt 100KB) { throw ($t.Code + ' 基线文件异常小: ' + $size) }

    "  OK  {0}.sqlite {1:N0} KB" -f $t.Code, ($size / 1KB) | Write-Host -ForegroundColor Green
    Remove-Item -Path ("env:" + $envKey)
}

Say '完成。上传前请确认 database\demo-baseline 下六个文件齐全。'
