<?php
require dirname(__DIR__) . '/vendor/autoload.php';
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
foreach (['plan','material','leader','warehouse','engineering','equipment','maintenance','quality','inspection','document','calibration'] as $w) {
    try {
        $data = app(App\Modules\Mes\Services\RoleWorkbenchInsightsService::class)->build($w);
        $table = $data['table'] ?? null;
        echo $w . ' OK trend=' . count($data['trend']['series']) . ' actions=' . count($data['actions']) . ' breakdown=' . count($data['breakdown']['items'])
            . ' table=' . ($table['title'] ?? 'null') . ' cols=' . count($table['columns'] ?? []) . ' rows=' . count($table['rows'] ?? []) . PHP_EOL;
    } catch (Throwable $e) {
        echo $w . ' ERROR ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . PHP_EOL;
    }
}

