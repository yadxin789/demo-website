<?php

namespace App\Modules\Erp\Database\Seeders;

use App\Modules\Erp\Models\Bom\BomAlternateGroup;
use App\Modules\Erp\Models\Bom\BomAlternateItem;
use App\Modules\Erp\Models\Bom\BomCategory;
use App\Modules\Erp\Models\Bom\BomCodeRule;
use App\Modules\Erp\Models\Bom\BomDocument;
use App\Modules\Erp\Models\Bom\BomEcnRecord;
use App\Modules\Erp\Models\Bom\BomHeader;
use App\Modules\Erp\Models\Bom\BomLine;
use App\Modules\Erp\Models\Bom\BomQuoteTier;
use App\Modules\Erp\Models\Bom\BomSetting;
use App\Modules\Erp\Models\Bom\BomTemplate;
use App\Modules\Erp\Models\MasterData\Material;
use App\Modules\Erp\Models\MasterData\MaterialMpn;
use App\Modules\Erp\Models\MasterData\Supplier;
use App\Modules\Erp\Services\Bom\BomProjectService;
use App\Modules\Erp\Services\Bom\BomSnapshotService;
use App\Modules\Erp\Support\BomCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * BOM 2.0 演示数据：分类目录、编码规则、模板、演示物料与阶梯价、
 * 一个完整六类工程（含层级、位号区间、替代料、ECN、两次快照、文档）。
 *
 * 幂等：工程已存在（同编码）时整段跳过，可重复执行。
 */
class BomDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedCategories();
        $this->seedCodeRules();
        $this->seedSettings();
        $this->seedTemplates();

        $product = $this->material('DM-AS-1001', 'AI 语音音箱整机', 'AS', 'AS/04/02', 'PCS', '整机演示产品');
        $materials = $this->seedMaterials();

        $bomCode = 'BOM-' . $product->material_code . '-V1.0';
        if (BomHeader::query()->where('bom_code', $bomCode)->exists()) {
            return;
        }

        $header = BomHeader::create([
            'bom_code' => $bomCode,
            'product_material_id' => $product->id,
            'version' => 'V1.0',
            'status' => BomHeader::STATUS_DRAFT,
            'name' => 'AI 语音音箱整机 BOM',
            'target_qty' => 1000,
            'effective_from' => now()->toDateString(),
            'remark' => '演示工程：覆盖六类子表、层级、替代料、ECN 与版本快照',
            'created_by' => 0,
        ]);

        $this->seedLines($header, $materials);
        $this->seedTiers($materials);
        $this->seedAlternates($header, $materials);
        $this->seedVersionsAndEcn($header);
        $this->seedDocuments($header);

        app(BomProjectService::class)->validate($header);
    }

    protected function seedCategories(): void
    {
        if (BomCategory::query()->exists()) {
            return;
        }

        $sort = 1;
        foreach (BomCatalog::catalog() as [$majorCode, $majorName, $mids]) {
            foreach ($mids as [$midCode, $midName, $smalls]) {
                if ($smalls === []) {
                    BomCategory::create([
                        'major_code' => $majorCode, 'major_name' => $majorName,
                        'mid_code' => $midCode, 'mid_name' => $midName,
                        'path' => "{$majorCode}/{$midCode}", 'sort_order' => $sort++,
                    ]);
                    continue;
                }
                foreach ($smalls as [$smallCode, $smallName]) {
                    BomCategory::create([
                        'major_code' => $majorCode, 'major_name' => $majorName,
                        'mid_code' => $midCode, 'mid_name' => $midName,
                        'small_code' => $smallCode, 'small_name' => $smallName,
                        'path' => "{$majorCode}/{$midCode}/{$smallCode}", 'sort_order' => $sort++,
                    ]);
                }
            }
        }
    }

    protected function seedCodeRules(): void
    {
        foreach ([
            'EL' => ['prefix' => 'EL', 'digits' => 6, 'next_seq' => 1001],
            'PL' => ['prefix' => 'PL', 'digits' => 6, 'next_seq' => 1001],
            'HW' => ['prefix' => 'HW', 'digits' => 6, 'next_seq' => 1001],
            'AS' => ['prefix' => 'AS', 'digits' => 6, 'next_seq' => 1001],
            'AX' => ['prefix' => 'AX', 'digits' => 6, 'next_seq' => 1001],
            'PK' => ['prefix' => 'PK', 'digits' => 6, 'next_seq' => 1001],
        ] as $major => $rule) {
            BomCodeRule::updateOrCreate(['major_code' => $major], $rule + ['sample' => $rule['prefix'] . '1001']);
        }
    }

    protected function seedSettings(): void
    {
        foreach (BomSetting::DEFAULTS as $key => $value) {
            BomSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    protected function seedTemplates(): void
    {
        if (BomTemplate::query()->where('is_builtin', true)->exists()) {
            return;
        }

        $templates = [
            ['二极管（整流/肖特基/TVS）', 'diode', ['vf' => ['正向压降', 'V', 0, 1.5, 0.9], 'if' => ['额定电流', 'A', 0, 100, 5], 'vr' => ['反向耐压', 'V', 0, 2000, 100]]],
            ['电解电容', 'ecap', ['cap' => ['容值', 'uF', 0, 100000, 470], 'volt' => ['耐压', 'V', 0, 500, 50], 'esr' => ['ESR', 'mΩ', 0, 5000, 200]]],
            ['功率电感', 'inductor', ['ind' => ['感值', 'uH', 0, 10000, 22], 'isat' => ['饱和电流', 'A', 0, 200, 3], 'dcr' => ['直流电阻', 'mΩ', 0, 5000, 100]]],
            ['MLCC 贴片电容', 'mlcc', ['cap' => ['容值', 'pF', 0, 100000000, 100000], 'volt' => ['耐压', 'V', 0, 1000, 50], 'tol' => ['精度', '%', 0, 100, 10]]],
            ['N 沟道 MOS', 'mos_n', ['vds' => ['VDS', 'V', 0, 1500, 60], 'id' => ['ID', 'A', 0, 500, 5], 'rds' => ['RDS(on)', 'mΩ', 0, 5000, 50]]],
        ];

        foreach ($templates as [$name, $category, $fields]) {
            $schema = ['fields' => []];
            foreach ($fields as $id => [$label, $unit, $min, $max, $warn]) {
                $schema['fields'][] = [
                    'fieldId' => $id, 'label' => $label, 'unit' => $unit, 'type' => 'number',
                    'required' => true, 'min' => $min, 'max' => $max, 'warnHigh' => $warn,
                ];
            }
            BomTemplate::create([
                'name' => $name,
                'category_key' => $category,
                'version' => '1.0.0',
                'schema' => $schema,
                'meta' => ['source' => 'builtin'],
                'is_builtin' => true,
            ]);
        }
    }

    /** @return array<string,Material> */
    protected function seedMaterials(): array
    {
        $definitions = [
            'r10k' => ['DM-EL-1001', '贴片电阻 10KΩ ±1% 1/10W', 'EL', 'EL/01/01', 'PCS', '0402', ['mpn' => 'RC0402FR-0710KL', 'mfr' => 'Yageo', 'price' => 0.006]],
            'r100r' => ['DM-EL-1002', '贴片电阻 100Ω ±1% 1/10W', 'EL', 'EL/01/01', 'PCS', '0402', ['mpn' => 'RC0402FR-07100RL', 'mfr' => 'Yageo', 'price' => 0.006]],
            'c100n' => ['DM-EL-1003', '贴片电容 100nF 50V X7R', 'EL', 'EL/02/01', 'PCS', '0603', ['mpn' => 'CC0603KRX7R9BB104', 'mfr' => 'Yageo', 'price' => 0.012]],
            'c10u' => ['DM-EL-1004', '贴片电容 10uF 25V X5R', 'EL', 'EL/02/01', 'PCS', '0805', ['mpn' => 'CL21A106KAYNNNE', 'mfr' => 'Samsung', 'price' => 0.05]],
            'ecap' => ['DM-EL-1005', '铝电解电容 470uF 25V', 'EL', 'EL/02/05', 'PCS', 'D8x12', ['mpn' => 'UVR1E471MPD', 'mfr' => 'Nichicon', 'price' => 0.28]],
            'l22u' => ['DM-EL-1006', '功率电感 22uH 3A', 'EL', 'EL/03/01', 'PCS', 'CD54', ['mpn' => 'CD54NP-220MC', 'mfr' => 'Sumida', 'price' => 0.42]],
            'ss34' => ['DM-EL-1007', '肖特基二极管 SS34 40V 3A', 'EL', 'EL/04/02', 'PCS', 'SMA', ['mpn' => 'SS34', 'mfr' => 'MDD', 'price' => 0.09]],
            'tvs' => ['DM-EL-1008', 'TVS 二极管 SMBJ15A', 'EL', 'EL/04/04', 'PCS', 'SMB', ['mpn' => 'SMBJ15A', 'mfr' => 'Littelfuse', 'price' => 0.16]],
            'mos' => ['DM-EL-1009', 'N 沟道 MOS AO3400 30V 5.7A', 'EL', 'EL/05/02', 'PCS', 'SOT-23', ['mpn' => 'AO3400A', 'mfr' => 'AOS', 'price' => 0.11]],
            'buck' => ['DM-EL-1010', '同步降压 IC TPS5430 3A', 'EL', 'EL/06/01', 'PCS', 'SOIC-8', ['mpn' => 'TPS5430DDAR', 'mfr' => 'TI', 'price' => 4.85]],
            'mcu' => ['DM-EL-1011', 'WiFi MCU ESP32-S3-WROOM-1', 'EL', 'EL/06/02', 'PCS', 'MODULE', ['mpn' => 'ESP32-S3-WROOM-1-N8R8', 'mfr' => 'Espressif', 'price' => 18.5]],
            'xtal' => ['DM-EL-1012', '无源晶振 40MHz 10ppm', 'EL', 'EL/07/01', 'PCS', '3225', ['mpn' => 'X322540MSB4SI', 'mfr' => 'YXC', 'price' => 0.55]],
            'usbc' => ['DM-EL-1013', 'Type-C 母座 16Pin 沉板', 'EL', 'EL/08/02', 'PCS', 'SMD', ['mpn' => 'TYPE-C-16P', 'mfr' => 'Amphenol', 'price' => 0.95]],
            'sw' => ['DM-EL-1014', '轻触开关 6x6x5 贴片', 'EL', 'EL/09/01', 'PCS', 'SMD', ['mpn' => 'TS-1187A', 'mfr' => 'XKB', 'price' => 0.08]],
            'pcb' => ['DM-EL-1015', '主板 PCB 4 层 1.6mm', 'EL', 'EL/10/03', 'PCS', '120x80mm', ['mpn' => 'PCB-MB-4L', 'mfr' => '嘉立创', 'price' => 8.6]],
            'front' => ['DM-PL-1001', '前壳 ABS 黑色 晒纹', 'PL', 'PL/01/01', 'PCS', 'ABS', []],
            'back' => ['DM-PL-1002', '后壳 ABS 黑色', 'PL', 'PL/02/02', 'PCS', 'ABS', []],
            'key' => ['DM-PL-1003', '电源按键 PC 透明', 'PL', 'PL/03/01', 'PCS', 'PC', []],
            'rear' => ['DM-HW-1001', '后板 SPCC t1.0 镀锌', 'HW', 'HW/01/01', 'PCS', 'SPCC', []],
            'heatsink' => ['DM-HW-1002', '铝挤散热器 60x40x15', 'HW', 'HW/02/01', 'PCS', 'AL6063', []],
            'screw' => ['DM-HW-1003', '自攻螺丝 M2.6x8 十字', 'HW', 'HW/03/02', 'PCS', 'SPCC', []],
            'standoff' => ['DM-HW-1004', '六角铜柱 M3x8', 'HW', 'HW/04/01', 'PCS', 'H62', []],
            'pcba' => ['DM-AS-1002', '主板 PCBA 半成品', 'AS', 'AS/01/01', 'PCS', 'PCBA', []],
            'speaker' => ['DM-AS-1003', '喇叭模组 4Ω 3W', 'AS', 'AS/02/02', 'PCS', 'MODULE', []],
            'solder' => ['DM-AX-1001', '无铅锡膏 SAC305', 'AX', 'AX/01/01', 'G', '500g', []],
            'glue' => ['DM-AX-1002', 'UV 胶 250ml', 'AX', 'AX/01/01', 'ML', '250ml', []],
            'tie' => ['DM-AX-1003', '尼龙扎带 3x100 白色', 'AX', 'AX/05/01', 'PCS', '3x100', []],
            'carton' => ['DM-PK-1001', '外箱 五层瓦楞 340x260x180', 'PK', 'PK/05/01', 'PCS', '瓦楞纸箱', []],
            'manual' => ['DM-PK-1002', '说明书 A5 双面彩色', 'PK', 'PK/02/01', 'PCS', '128g 铜版纸', []],
            'label' => ['DM-PK-1003', '铭牌贴纸 60x30', 'PK', 'PK/03/01', 'PCS', 'PET', []],
        ];

        $materials = [];
        foreach ($definitions as $key => [$code, $name, $major, $sub, $unit, $package, $extra]) {
            $material = $this->material($code, $name, $major, $sub, $unit, $package, $extra['mfr'] ?? null);

            if (! empty($extra['mpn']) && ! MaterialMpn::query()->where('material_id', $material->id)->exists()) {
                $supplierId = Supplier::query()->value('id');
                $exists = MaterialMpn::query()
                    ->where('mpn', $extra['mpn'])
                    ->where('manufacturer', $extra['mfr'] ?? '')
                    ->exists();

                if (! $exists) {
                    MaterialMpn::create([
                        'material_id' => $material->id,
                        'mpn' => $extra['mpn'],
                        'manufacturer' => $extra['mfr'] ?? null,
                        'supplier_id' => $supplierId,
                        'is_primary' => 1,
                    ]);
                }
            }

            $materials[$key] = $material;
        }

        return $materials;
    }

    protected function material(string $code, string $name, string $major, string $sub, string $unit, string $package, ?string $brand = null): Material
    {
        return Material::updateOrCreate(['material_code' => $code], [
            'category_code' => $major,
            'subcategory_code' => $sub,
            'name' => $name,
            'spec' => $brand ?: ($package ?: '演示规格'),
            'package' => $package,
            'unit' => $unit,
            'status' => 1,
            'cost_price' => 0,
        ]);
    }

    protected function seedLines(BomHeader $header, array $materials): void
    {
        if ($header->lines()->exists()) {
            return;
        }

        $service = app(BomProjectService::class);
        $supplier = Supplier::query()->value('id');

        $pcba = $service->addLine($header, [
            'category' => 'assembly',
            'subcategory' => 'AS/01/01',
            'material_id' => $materials['pcba']->id,
            'name' => '主板 PCBA 半成品',
            'spec' => '含贴片与插件工段',
            'quantity' => 1,
            'unit' => 'PCS',
            'notes' => '子件挂在下面（层级演示）',
        ]);

        $electronic = [
            ['r10k', 'R1-R24', '10K', '0402', '贴片电阻 10K', 'EL/01/01', 24, 1.0, 'TOP'],
            ['r100r', 'R25-R36', '100R', '0402', '贴片电阻 100R', 'EL/01/01', 12, 1.0, 'TOP'],
            ['c100n', 'C1-C30', '100nF', '0603', '去耦电容', 'EL/02/01', 30, 1.0, 'TOP'],
            ['c10u', 'C31-C40', '10uF', '0805', '储能电容', 'EL/02/01', 10, 1.0, 'TOP'],
            ['ecap', 'C41', '470uF/25V', 'D8x12', '输入滤波电解', 'EL/02/05', 1, 1.0, 'TOP'],
            ['l22u', 'L1', '22uH', 'CD54', '降压电感', 'EL/03/01', 1, 1.0, 'TOP'],
            ['ss34', 'D1-D4', 'SS34', 'SMA', '整流肖特基', 'EL/04/02', 4, 1.0, 'TOP'],
            ['tvs', 'D5', 'SMBJ15A', 'SMB', '输入 TVS', 'EL/04/04', 1, 1.0, 'TOP'],
            ['mos', 'Q1-Q4', 'AO3400', 'SOT-23', 'N-MOS 开关', 'EL/05/02', 4, 1.0, 'TOP'],
            ['buck', 'U1', 'TPS5430', 'SOIC-8', '5V 降压', 'EL/06/01', 1, 1.0, 'TOP'],
            ['mcu', 'U2', 'ESP32-S3', 'MODULE', 'WiFi MCU', 'EL/06/02', 1, 1.0, 'TOP'],
            ['xtal', 'Y1', '40MHz', '3225', '主时钟', 'EL/07/01', 1, 1.0, 'TOP'],
            ['usbc', 'J1', 'Type-C 16P', 'SMD', '供电与调试', 'EL/08/02', 1, 1.0, 'TOP'],
            ['sw', 'SW1-SW3', '6x6x5', 'SMD', '功能按键', 'EL/09/01', 3, 1.0, 'TOP'],
            ['pcb', 'PCB1', '4 层板', '120x80', '主板光板', 'EL/10/03', 1, 1.0, 'TOP'],
        ];

        $lineNo = 0;
        foreach ($electronic as [$key, $designators, $value, $footprint, $spec, $sub, $qty, $loss, $side]) {
            $lineNo++;
            $line = $service->addLine($header, [
                'category' => 'electronic',
                'subcategory' => $sub,
                'material_id' => $materials[$key]->id,
                'designator' => $designators,
                'value' => $value,
                'footprint' => $footprint,
                'spec' => $spec,
                'quantity' => $qty,
                'unit' => 'PCS',
                'loss_rate' => $loss,
                'mount_type' => 'SMT',
                'side' => $side,
                'parent_id' => $pcba->id,
                'source_tool' => 'Altium Designer',
                'notes' => $designators === '' ? null : null,
            ]);

            // 少量关键件标记
            if (in_array($key, ['buck', 'mcu', 'pcb'], true)) {
                $line->forceFill(['is_critical' => true])->save();
            }
        }

        $plastic = [
            ['front', '前壳 ABS 黑色', 'PL/01/01', 1, ['material' => 'ABS', 'color' => '黑色', 'surface' => '晒纹', 'weight' => 62, 'mold_no' => 'M-FR-001', 'cavity' => 1, 'tolerance' => '±0.2']],
            ['back', '后壳 ABS 黑色', 'PL/02/02', 1, ['material' => 'ABS', 'color' => '黑色', 'surface' => '晒纹', 'weight' => 48, 'mold_no' => 'M-BK-001', 'cavity' => 1, 'tolerance' => '±0.2']],
            ['key', '电源按键 PC 透明', 'PL/03/01', 1, ['material' => 'PC', 'color' => '透明', 'surface' => '高光', 'weight' => 1.6, 'cavity' => 4]],
        ];

        foreach ($plastic as [$key, $name, $sub, $qty, $attrs]) {
            $service->addLine($header, array_merge([
                'category' => 'plastic',
                'subcategory' => $sub,
                'material_id' => $materials[$key]->id,
                'name' => $name,
                'quantity' => $qty,
                'unit' => 'PCS',
            ], $attrs));
        }

        $hardware = [
            ['rear', '后板 SPCC t1.0', 'HW/01/01', 1, ['material' => 'SPCC', 'thickness' => 1.0, 'surface' => '镀锌', 'process' => '冲压', 'weight' => 85]],
            ['heatsink', '铝挤散热器', 'HW/02/01', 1, ['material' => 'AL6063', 'surface' => '阳极氧化', 'process' => 'CNC', 'weight' => 56]],
            ['screw', '自攻螺丝 M2.6x8', 'HW/03/02', 8, ['material' => 'SPCC', 'surface' => '镀镍', 'weight' => 0.6]],
            ['standoff', '六角铜柱 M3x8', 'HW/04/01', 4, ['material' => 'H62', 'surface' => '镀镍', 'weight' => 1.2]],
        ];

        foreach ($hardware as [$key, $name, $sub, $qty, $attrs]) {
            $service->addLine($header, array_merge([
                'category' => 'hardware',
                'subcategory' => $sub,
                'material_id' => $materials[$key]->id,
                'name' => $name,
                'quantity' => $qty,
                'unit' => 'PCS',
                'loss_rate' => $key === 'screw' ? 3 : 0,
            ], $attrs));
        }

        $service->addLine($header, [
            'category' => 'assembly',
            'subcategory' => 'AS/02/02',
            'material_id' => $materials['speaker']->id,
            'name' => '喇叭模组 4Ω 3W',
            'model' => 'SPK-4030',
            'quantity' => 1,
            'unit' => 'PCS',
        ]);

        $service->addLine($header, [
            'category' => 'auxiliary',
            'subcategory' => 'AX/01/01',
            'material_id' => $materials['solder']->id,
            'name' => '无铅锡膏 SAC305',
            'spec' => '500g/瓶',
            'brand' => '千住',
            'quantity' => 0.02,
            'unit' => 'G',
            'setup_quantity' => 50,
            'notes' => '按每台 0.02g 计，换线准备 50g',
        ]);

        $service->addLine($header, [
            'category' => 'auxiliary',
            'subcategory' => 'AX/02/01',
            'material_id' => $materials['glue']->id,
            'name' => 'UV 胶 250ml',
            'spec' => '250ml/支',
            'quantity' => 0.5,
            'unit' => 'ML',
            'flags' => [BomLine::FLAG_CONSUMABLE],
        ]);

        $service->addLine($header, [
            'category' => 'auxiliary',
            'subcategory' => 'AX/05/01',
            'material_id' => $materials['tie']->id,
            'name' => '尼龙扎带 3x100',
            'quantity' => 2,
            'unit' => 'PCS',
        ]);

        $packaging = [
            ['carton', '外箱 五层瓦楞', 'PK/05/01', 0.1, ['material' => '瓦楞纸箱', 'print_content' => '唛头 + 条码']],
            ['manual', '说明书 A5', 'PK/02/01', 1, ['material' => '彩盒', 'print_content' => '中英文']],
            ['label', '铭牌贴纸 60x30', 'PK/03/01', 1, ['material' => '标签', 'print_content' => '型号/SN/认证标识']],
        ];

        foreach ($packaging as [$key, $name, $sub, $qty, $attrs]) {
            $service->addLine($header, array_merge([
                'category' => 'packaging',
                'subcategory' => $sub,
                'material_id' => $materials[$key]->id,
                'name' => $name,
                'quantity' => $qty,
                'unit' => 'PCS',
            ], $attrs));
        }

        // 包材 10 台一箱，用量按 1/10 计并向上取整
        BomLine::query()->where('bom_header_id', $header->id)
            ->where('material_id', $materials['carton']->id)
            ->update(['rounding_multiple' => 0.1, 'setup_quantity' => 0]);
    }

    protected function seedTiers(array $materials): void
    {
        $supplierId = Supplier::query()->value('id');
        $priceTable = [
            'r10k' => [0.006, 0.005, 0.004], 'r100r' => [0.006, 0.005, 0.004],
            'c100n' => [0.012, 0.010, 0.008], 'c10u' => [0.05, 0.042, 0.036],
            'ecap' => [0.28, 0.25, 0.22], 'l22u' => [0.42, 0.38, 0.34],
            'ss34' => [0.09, 0.08, 0.07], 'tvs' => [0.16, 0.14, 0.12],
            'mos' => [0.11, 0.10, 0.09], 'buck' => [4.85, 4.60, 4.30],
            'mcu' => [18.5, 17.8, 16.9], 'xtal' => [0.55, 0.50, 0.45],
            'usbc' => [0.95, 0.88, 0.80], 'sw' => [0.08, 0.07, 0.06],
            'pcb' => [8.6, 8.1, 7.5],
            'front' => [6.8, 6.4, 6.0], 'back' => [5.6, 5.2, 4.9], 'key' => [0.35, 0.32, 0.30],
            'rear' => [3.2, 3.0, 2.8], 'heatsink' => [2.4, 2.2, 2.0],
            'screw' => [0.05, 0.045, 0.04], 'standoff' => [0.12, 0.11, 0.10],
            'pcba' => [58.0, 56.0, 54.0], 'speaker' => [3.6, 3.4, 3.2],
            'solder' => [0.35, 0.33, 0.31], 'glue' => [0.16, 0.15, 0.14], 'tie' => [0.02, 0.018, 0.016],
            'carton' => [4.2, 4.0, 3.8], 'manual' => [0.45, 0.42, 0.40], 'label' => [0.12, 0.11, 0.10],
        ];

        foreach ($priceTable as $key => $prices) {
            $material = $materials[$key] ?? null;
            if (! $material || BomQuoteTier::query()->where('material_id', $material->id)->exists()) {
                continue;
            }

            foreach ([1, 100, 1000] as $index => $moq) {
                BomQuoteTier::create([
                    'material_id' => $material->id,
                    'supplier_id' => $supplierId,
                    'spn' => 'SPN-' . $material->material_code,
                    'moq' => $moq,
                    'unit_price' => $prices[$index],
                    'currency' => 'CNY',
                    'valid_from' => now()->subMonths(2)->toDateString(),
                    'valid_to' => now()->addMonths(10)->toDateString(),
                ]);
            }
        }
    }

    protected function seedAlternates(BomHeader $header, array $materials): void
    {
        if ($header->alternateGroups()->exists()) {
            return;
        }

        $group = BomAlternateGroup::create([
            'bom_header_id' => $header->id,
            'material_id' => $materials['ecap']->id,
            'title' => '470uF 电解电容替代组',
            'note' => '原厂交期长，允许同规格不同品牌替代',
        ]);

        BomAlternateItem::create([
            'group_id' => $group->id,
            'material_id' => $materials['ecap']->id,
            'is_primary' => true,
            'level' => BomAlternateItem::LEVEL_FULL,
            'priority' => 1,
        ]);

        BomAlternateItem::create([
            'group_id' => $group->id,
            'mpn' => 'UVR1E471MPD（Rubycon 同规格）',
            'level' => BomAlternateItem::LEVEL_FULL,
            'priority' => 2,
            'review_note' => '硬件已确认纹波与寿命满足要求',
        ]);

        BomAlternateItem::create([
            'group_id' => $group->id,
            'mpn' => 'ECE-A1EKN471（松下）',
            'level' => BomAlternateItem::LEVEL_LIMITED,
            'priority' => 3,
            'condition' => '仅当纹波电流 < 1.2A 的订单可用',
            'review_note' => '需品质复核纹波余量',
        ]);
    }

    protected function seedVersionsAndEcn(BomHeader $header): void
    {
        $snapshots = app(BomSnapshotService::class);

        $first = $snapshots->create($header, 'V1.0-' . now()->subDays(3)->format('YmdHis'));

        // 制造一次差异：MCU 涨 0.5，然后打第二个快照
        $mcuLine = $header->lines()->whereNotNull('material_id')->get()
            ->first(fn (BomLine $line) => $line->material?->material_code === 'DM-EL-1011');

        if ($mcuLine) {
            $mcuLine->forceFill(['notes' => 'Q4 涨价，已同步采购'])->save();
        }

        $snapshots->create($header, 'V1.0-' . now()->subDay()->format('YmdHis'));

        BomEcnRecord::create([
            'bom_header_id' => $header->id,
            'code' => 'ECN-' . $header->bom_code . '-001',
            'change_type' => BomEcnRecord::TYPE_REPLACE,
            'content' => 'U1 由 TPS5430 更换为 TPS5430DDA（同封装，散热焊盘加大）',
            'reason' => '原批次散热余量不足，夏季高温告警',
            'status' => BomEcnRecord::EFFECTIVE,
            'effective_mode' => BomEcnRecord::MODE_IMMEDIATE,
            'effective_date' => now()->subDay()->toDateString(),
            'impact' => '不影响结构件与包装，产线钢网需同步更新',
            'disposal' => '库存 320pcs 退回供应商换货',
            'affected_version' => 'V1.0',
            'snapshot_id' => $first->id,
            'actor_id' => null,
        ]);

        BomEcnRecord::create([
            'bom_header_id' => $header->id,
            'code' => 'ECN-' . $header->bom_code . '-002',
            'change_type' => BomEcnRecord::TYPE_MODIFY,
            'content' => '外箱由 340x260x180 改为 350x270x190，适配新泡沫内衬',
            'reason' => '运输跌落测试不合格',
            'status' => BomEcnRecord::STATUS_PENDING,
            'effective_mode' => BomEcnRecord::MODE_BATCH,
            'batch_no' => 'B2026-12',
            'impact' => '包装料用量不变，仅尺寸变更',
            'affected_version' => 'V1.0',
            'actor_id' => null,
        ]);
    }

    protected function seedDocuments(BomHeader $header): void
    {
        if ($header->documents()->exists()) {
            return;
        }

        $content = "AI 语音音箱整机 BOM 演示规格书\n生成时间：" . now()->toDateTimeString() . "\n\n1. 电气参数：输入 5V/2A，输出 3W。\n2. 结构：前后壳 ABS，后板 SPCC t1.0。\n";
        $path = 'bom-documents/demo/bom-demo-spec.txt';
        Storage::disk('local')->put($path, $content);

        BomDocument::create([
            'bom_header_id' => $header->id,
            'category' => 'spec',
            'title' => '整机规格书（演示）',
            'doc_version' => 'V1.0',
            'file_path' => $path,
            'original_name' => 'bom-demo-spec.txt',
            'mime' => 'text/plain',
            'size' => strlen($content),
            'confidentiality' => 'normal',
            'uploaded_by' => null,
        ]);

        BomDocument::create([
            'bom_header_id' => $header->id,
            'material_id' => $header->lines()->value('material_id'),
            'category' => 'drawing',
            'title' => '主板装配图（演示占位）',
            'doc_version' => 'V1.0',
            'file_path' => $path,
            'original_name' => 'assembly-drawing.txt',
            'mime' => 'text/plain',
            'size' => strlen($content),
            'confidentiality' => 'confidential',
            'uploaded_by' => null,
        ]);
    }
}
