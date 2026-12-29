<?php

namespace App\Modules\Erp\Services\Bom;

use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\MasterData\Material;
use App\Modules\Erp\Models\MasterData\MaterialMpn;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * 六类子表导入：上传 → 识别来源工具 → 列对位 → 归类预览 → 确认入工程。
 *
 * 支持的来源：Altium / KiCad / OrCAD / PADS / 立创EDA / Xpedition（电子料），
 * SolidWorks / Creo / NX / Inventor / AutoCAD（塑胶、五金），以及通用表格。
 * 文件只落到 storage/app/private/bom-import 下的临时目录，确认或过期后清理。
 */
class BomEngineeringImportService
{
    public const SESSION_KEY = 'erp.bom.import';

    public const MAX_ROWS = 3000;

    public function __construct(
        protected BomProjectService $projects,
        protected BomCodeService $codes,
    ) {
    }

    /** 暂存上传文件，返回 token（同时写 session，页面刷新后可继续）。 */
    public function stage(UploadedFile $file, string $category): string
    {
        $token = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
        $path = 'bom-import/' . $token . '.' . $extension;

        Storage::disk('local')->putFileAs('bom-import', $file, $token . '.' . $extension);

        $staged = session(self::SESSION_KEY, []);
        $staged[$token] = [
            'path' => $path,
            'name' => $file->getClientOriginalName(),
            'category' => $category,
            'at' => now()->toDateTimeString(),
        ];
        session([self::SESSION_KEY => $staged]);

        return $token;
    }

    public function staged(string $token): ?array
    {
        return session(self::SESSION_KEY, [])[$token] ?? null;
    }

    public function forget(string $token): void
    {
        $staged = session(self::SESSION_KEY, []);
        $entry = $staged[$token] ?? null;

        if ($entry && ! empty($entry['path'])) {
            Storage::disk('local')->delete($entry['path']);
        }

        unset($staged[$token]);
        session([self::SESSION_KEY => $staged]);
    }

    public function absolutePath(string $token): string
    {
        $entry = $this->staged($token);

        if (! $entry) {
            throw new RuntimeException('导入文件已过期，请重新上传。');
        }

        $path = Storage::disk('local')->path($entry['path']);

        if (! is_file($path)) {
            throw new RuntimeException('导入文件不存在，请重新上传。');
        }

        return $path;
    }

    /**
     * 读表：取第一个非空工作表，首行当表头。
     *
     * @return array{headers: array<int,string>, rows: array<int,array<int,string>>}
     */
    public function read(string $absolutePath): array
    {
        $reader = IOFactory::createReaderForFile($absolutePath);
        $reader->setReadDataOnly(true);
        $sheet = $reader->load($absolutePath)->getActiveSheet();
        $matrix = $sheet->toArray(null, true, false, false);

        $headers = [];
        $rows = [];

        foreach ($matrix as $index => $row) {
            $values = array_map(fn ($value): string => trim((string) $value), $row);

            if (implode('', $values) === '') {
                continue;
            }

            if ($headers === []) {
                $headers = $values;
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                break;
            }

            $rows[] = $values;
        }

        if ($headers === []) {
            throw new RuntimeException('文件里没有可识别的表头。');
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * 列对位 + 归类预览。
     *
     * @return array{headers: array, mapping: array, unmapped: array, missing: array, tool: string, tool_label: string, preview: array, total: int}
     */
    public function preview(string $absolutePath, string $category, array $overrideMapping = [], ?string $tool = null): array
    {
        $parsed = $this->read($absolutePath);
        $family = BomCatalog::fields()[$category]['family'] ?? 'generic';
        $info = BomCatalog::mapHeaders($parsed['headers'], $family, $tool);

        $mapping = $overrideMapping !== []
            ? array_filter($overrideMapping, fn ($value): bool => $value !== '' && $value !== null)
            : $info['mapping'];

        $preview = [];
        foreach (array_slice($parsed['rows'], 0, 20) as $index => $row) {
            $preview[] = $this->mapRow($row, $parsed['headers'], $mapping, $category, $index + 1);
        }

        return [
            'headers' => $parsed['headers'],
            'mapping' => $mapping,
            'unmapped' => $info['unmapped'],
            'missing' => $info['missing'],
            'tool' => $info['tool'],
            'tool_label' => $info['tool_label'],
            'preview' => $preview,
            'total' => count($parsed['rows']),
        ];
    }

    /**
     * 正式导入：逐行 addLine，位号冲突/缺关键字段的行跳过并记原因。
     *
     * @return array{imported:int, skipped:int, created_materials:int, errors:array<int,string>}
     */
    public function import(BomHeader $header, string $absolutePath, string $category, array $mapping, array $options = []): array
    {
        $parsed = $this->read($absolutePath);
        $tool = (string) ($options['tool'] ?? 'generic');
        $createMaterials = (bool) ($options['create_materials'] ?? false);
        $stats = ['imported' => 0, 'skipped' => 0, 'created_materials' => 0, 'errors' => []];

        foreach ($parsed['rows'] as $index => $row) {
            $data = $this->mapRow($row, $parsed['headers'], $mapping, $category, $index + 1);

            if ($this->isEmptyRow($data)) {
                continue;
            }

            $material = $this->resolveMaterial($data);

            if (! $material && $createMaterials) {
                $material = $this->createMaterial($data, $category);
                $stats['created_materials']++;
            }

            $payload = array_merge($data, [
                'category' => $category,
                'material_id' => $material?->id,
                'source_tool' => BomCatalog::toolLabel($tool, BomCatalog::fields()[$category]['family'] ?? 'generic'),
                'quantity' => $data['quantity'] ?? 1,
            ]);

            try {
                $this->projects->addLine($header, $payload);
                $stats['imported']++;
            } catch (\Throwable $exception) {
                $stats['skipped']++;
                $stats['errors'][] = '第 ' . ($index + 1) . ' 条：' . $exception->getMessage();
            }
        }

        return $stats;
    }

    protected function isEmptyRow(array $data): bool
    {
        foreach (['designator', 'value', 'part_number', 'name', 'spec', 'mpn'] as $key) {
            if (! empty($data[$key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * 一行 → 表单字段（含分类猜测）。
     */
    public function mapRow(array $row, array $headers, array $mapping, string $category, int $rowNumber): array
    {
        $data = [];
        $extras = [];

        foreach ($headers as $columnIndex => $header) {
            $header = (string) $header;
            $value = $row[$columnIndex] ?? null;
            $value = $value === null ? null : trim((string) $value);

            if ($value === '') {
                $value = null;
            }

            $key = array_search($header, $mapping, true);

            if ($key === false) {
                if ($value !== null && $header !== '') {
                    $extras[$header] = $value;
                }
                continue;
            }

            $data[$key] = $value;
        }

        if (! empty($data['quantity']) && is_numeric(str_replace(',', '', (string) $data['quantity']))) {
            $data['quantity'] = (float) str_replace(',', '', (string) $data['quantity']);
        }

        $name = $data['value'] ?? ($data['name'] ?? null);
        $subcategory = BomCatalog::classify($category, $name, $data['spec'] ?? null, $data['footprint'] ?? null, $data['mpn'] ?? null);

        $data['subcategory'] = $subcategory ?? (BomCatalog::MAJOR_BY_CATEGORY[$category] . '/01');
        $data['_row'] = $rowNumber;
        $data['_subcategory_label'] = $this->subcategoryLabel($data['subcategory']);
        $data['_extras'] = $extras;

        return $data;
    }

    protected function subcategoryLabel(string $path): string
    {
        foreach (BomCatalog::catalog() as [$major, $majorName, $mids]) {
            foreach ($mids as [$midCode, $midName, $smalls]) {
                if ($path === "{$major}/{$midCode}") {
                    return $midName;
                }
                foreach ($smalls as [$smallCode, $smallName]) {
                    if ($path === "{$major}/{$midCode}/{$smallCode}") {
                        return $midName . ' / ' . $smallName;
                    }
                }
            }
        }

        return $path;
    }

    public function resolveMaterial(array $data): ?Material
    {
        $code = $data['part_number'] ?? null;
        if ($code) {
            $material = Material::query()->where('material_code', $code)->first();
            if ($material) {
                return $material;
            }
        }

        $mpn = $data['mpn'] ?? null;
        if ($mpn) {
            $materialId = MaterialMpn::query()->where('mpn', $mpn)->value('material_id');
            if ($materialId) {
                return Material::query()->find($materialId);
            }
        }

        return null;
    }

    protected function createMaterial(array $data, string $category): Material
    {
        $major = BomCatalog::MAJOR_BY_CATEGORY[$category];
        $code = $this->codes->next($major);

        $material = Material::create([
            'material_code' => $code,
            'category_code' => $major,
            'subcategory_code' => $data['subcategory'] ?? null,
            'name' => mb_substr((string) ($data['value'] ?? $data['name'] ?? '未命名物料'), 0, 120),
            'spec' => mb_substr((string) ($data['spec'] ?? ''), 0, 250) ?: null,
            'package' => mb_substr((string) ($data['footprint'] ?? ''), 0, 64) ?: null,
            'unit' => (string) ($data['unit'] ?? 'PCS'),
            'status' => 1,
            'cost_price' => is_numeric($data['unit_price'] ?? null) ? (float) $data['unit_price'] : 0,
            'remark' => 'BOM 导入自动建号',
        ]);

        if (! empty($data['mpn'])) {
            MaterialMpn::create([
                'material_id' => $material->id,
                'mpn' => mb_substr((string) $data['mpn'], 0, 180),
                'manufacturer' => mb_substr((string) ($data['manufacturer'] ?? ''), 0, 120) ?: null,
                'is_primary' => 1,
            ]);
        }

        return $material;
    }
}
