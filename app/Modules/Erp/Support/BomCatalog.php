<?php

namespace App\Modules\Erp\Support;

use App\Modules\Erp\Models\Bom\BomLine;

/**
 * BOM 六类子表的字段字典、分类目录、导入列档案与自动归类规则。
 *
 * 这里只放"数据"，业务逻辑在 Services\Bom\* 里：
 *  - fields()     六类子表的表头（core 落库列 / attr 落 attrs JSON / material 取物料主数据）
 *  - catalog()    6 大类 / 38 中类 / 小类的分类目录
 *  - profiles()   各家 EDA / 结构设计软件的列名档案，导入时按别名逐列对位
 *  - classify()   导入时按名称/规格/封装关键字猜小类
 */
class BomCatalog
{
    public const CATEGORY_LABELS = [
        'electronic' => '电子料',
        'plastic' => '塑胶料',
        'hardware' => '五金料',
        'assembly' => '部件料',
        'auxiliary' => '辅料',
        'packaging' => '包装料',
    ];

    public const MAJOR_BY_CATEGORY = [
        'electronic' => 'EL',
        'plastic' => 'PL',
        'hardware' => 'HW',
        'assembly' => 'AS',
        'auxiliary' => 'AX',
        'packaging' => 'PK',
    ];

    public const CATEGORY_BY_MAJOR = [
        'EL' => 'electronic',
        'PL' => 'plastic',
        'HW' => 'hardware',
        'AS' => 'assembly',
        'AX' => 'auxiliary',
        'PK' => 'packaging',
    ];

    /** 六类子表表头：source = core（bom_lines 列）/ attr（attrs JSON）/ material（物料主数据）/ computed */
    public static function fields(): array
    {
        $qty = ['key' => 'quantity', 'label' => '数量', 'type' => 'number', 'source' => 'core', 'editable' => true, 'width' => 80];
        $unit = ['key' => 'unit', 'label' => '单位', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 60];
        $price = ['key' => 'unit_price', 'label' => '单价', 'type' => 'number', 'source' => 'core', 'editable' => true, 'width' => 90];
        $notes = ['key' => 'notes', 'label' => '备注', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 160];
        $supplier = ['key' => 'supplier', 'label' => '供应商', 'type' => 'text', 'source' => 'material', 'editable' => false, 'width' => 130];
        $lineNo = ['key' => 'line_no', 'label' => '序号', 'type' => 'int', 'source' => 'core', 'editable' => false, 'width' => 56];
        $partNo = ['key' => 'part_number', 'label' => '物料编码', 'type' => 'text', 'source' => 'material', 'editable' => false, 'width' => 150];

        return [
            'electronic' => [
                'label' => '电子料',
                'family' => 'eda',
                'description' => 'PCB 贴装/插件物料，表头是 Altium / KiCad / OrCAD / PADS / 立创EDA / Xpedition 的并集',
                'fields' => [
                    $lineNo,
                    ['key' => 'designator', 'label' => '位号', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 150],
                    ['key' => 'part_number', 'label' => '内部料号', 'type' => 'text', 'source' => 'material', 'editable' => false, 'width' => 140],
                    ['key' => 'value', 'label' => '名称/值 (Comment)', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 170],
                    ['key' => 'footprint', 'label' => '封装 (Footprint)', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 150],
                    ['key' => 'spec', 'label' => '规格 (Description)', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 200],
                    ['key' => 'datasheet', 'label' => '数据手册', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 170],
                    ['key' => 'device_type', 'label' => '器件类型', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 130],
                    ['key' => 'library_ref', 'label' => '库参考', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 150],
                    ['key' => 'sheet_name', 'label' => '原理图页', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 130],
                    $qty,
                    $unit,
                    ['key' => 'mount_type', 'label' => '贴装方式', 'type' => 'select', 'source' => 'core', 'editable' => true, 'width' => 96, 'options' => [
                        'SMT' => 'SMT 贴片', 'DIP' => 'DIP 插件', 'HAND' => '手焊', 'ASSEMBLY' => '整机组装',
                    ]],
                    ['key' => 'side', 'label' => '装配面', 'type' => 'select', 'source' => 'core', 'editable' => true, 'width' => 90, 'options' => [
                        'TOP' => 'Top 面', 'BOTTOM' => 'Bottom 面',
                    ]],
                    ['key' => 'manufacturer', 'label' => '制造商', 'type' => 'text', 'source' => 'material', 'editable' => false, 'width' => 130],
                    ['key' => 'mpn', 'label' => '制造商料号 (MPN)', 'type' => 'text', 'source' => 'material', 'editable' => true, 'width' => 170],
                    ['key' => 'alt_mpn', 'label' => '第二料号', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 150],
                    $supplier,
                    ['key' => 'spn', 'label' => '供应商料号', 'type' => 'text', 'source' => 'material', 'editable' => false, 'width' => 130],
                    ['key' => 'supplier2', 'label' => '第二供应商', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 120],
                    ['key' => 'spn2', 'label' => '第二供应商料号', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 130],
                    $price,
                    ['key' => 'source_tool', 'label' => '来源工具', 'type' => 'text', 'source' => 'core', 'editable' => false, 'width' => 110],
                    $notes,
                ],
            ],
            'plastic' => [
                'label' => '塑胶料',
                'family' => 'cad',
                'description' => '塑胶结构件：材料、颜色、表面处理、模具与穴数、单重、尺寸、公差',
                'fields' => [
                    $lineNo, $partNo,
                    ['key' => 'name', 'label' => '名称', 'type' => 'text', 'source' => 'material', 'editable' => true, 'width' => 160],
                    ['key' => 'spec', 'label' => '描述', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 180],
                    ['key' => 'drawing_no', 'label' => '图号', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 120],
                    ['key' => 'revision', 'label' => '版本', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 70],
                    ['key' => 'material', 'label' => '材料', 'type' => 'select', 'source' => 'attr', 'editable' => true, 'width' => 120, 'options' => [
                        'ABS' => 'ABS', 'PC' => 'PC', 'PC+ABS' => 'PC+ABS', 'PP' => 'PP', 'POM' => 'POM',
                        'PA66' => 'PA66', 'PMMA' => 'PMMA', 'TPU' => 'TPU', '其他' => '其他',
                    ]],
                    ['key' => 'color', 'label' => '颜色', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 90],
                    ['key' => 'surface', 'label' => '表面处理', 'type' => 'select', 'source' => 'attr', 'editable' => true, 'width' => 120, 'options' => [
                        '晒纹' => '晒纹', '高光' => '高光', '喷油' => '喷油', '电镀' => '电镀', '丝印' => '丝印', '无' => '无',
                    ]],
                    ['key' => 'mold_no', 'label' => '模具号', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 110],
                    ['key' => 'cavity', 'label' => '穴数', 'type' => 'int', 'source' => 'attr', 'editable' => true, 'width' => 70],
                    ['key' => 'weight', 'label' => '单重(g)', 'type' => 'number', 'source' => 'attr', 'editable' => true, 'width' => 90],
                    ['key' => 'dimensions', 'label' => '外形尺寸', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 150],
                    ['key' => 'tolerance', 'label' => '公差', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 110],
                    $qty, $unit, $supplier, $price, $notes,
                ],
            ],
            'hardware' => [
                'label' => '五金料',
                'family' => 'cad',
                'description' => '五金结构件：材质、料厚、表面处理、加工工艺、单重、尺寸、公差',
                'fields' => [
                    $lineNo, $partNo,
                    ['key' => 'name', 'label' => '名称', 'type' => 'text', 'source' => 'material', 'editable' => true, 'width' => 160],
                    ['key' => 'spec', 'label' => '描述', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 180],
                    ['key' => 'drawing_no', 'label' => '图号', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 120],
                    ['key' => 'revision', 'label' => '版本', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 70],
                    ['key' => 'material', 'label' => '材质', 'type' => 'select', 'source' => 'attr', 'editable' => true, 'width' => 120, 'options' => [
                        'SPCC' => 'SPCC 冷轧板', 'SECC' => 'SECC 电镀锌板', 'SUS304' => 'SUS304', 'SUS301' => 'SUS301',
                        'AL5052' => 'AL5052', 'AL6063' => 'AL6063', 'H62' => 'H62 黄铜', '其他' => '其他',
                    ]],
                    ['key' => 'thickness', 'label' => '料厚(mm)', 'type' => 'number', 'source' => 'attr', 'editable' => true, 'width' => 90],
                    ['key' => 'surface', 'label' => '表面处理', 'type' => 'select', 'source' => 'attr', 'editable' => true, 'width' => 120, 'options' => [
                        '镀锌' => '镀锌', '镀镍' => '镀镍', '阳极氧化' => '阳极氧化', '喷粉' => '喷粉',
                        '电泳' => '电泳', '钝化' => '钝化', '无' => '无',
                    ]],
                    ['key' => 'process', 'label' => '加工工艺', 'type' => 'select', 'source' => 'attr', 'editable' => true, 'width' => 110, 'options' => [
                        '冲压' => '冲压', 'CNC' => 'CNC', '压铸' => '压铸', '折弯' => '折弯', '车削' => '车削', '其他' => '其他',
                    ]],
                    ['key' => 'dimensions', 'label' => '外形尺寸', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 150],
                    ['key' => 'weight', 'label' => '单重(g)', 'type' => 'number', 'source' => 'attr', 'editable' => true, 'width' => 90],
                    ['key' => 'tolerance', 'label' => '公差', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 110],
                    $qty, $unit, $supplier, $price, $notes,
                ],
            ],
            'assembly' => [
                'label' => '部件料',
                'family' => 'generic',
                'description' => '半成品/组件：型号规格、组成说明（可关联子工程）、数量与供应商',
                'fields' => [
                    $lineNo, $partNo,
                    ['key' => 'name', 'label' => '名称', 'type' => 'text', 'source' => 'material', 'editable' => true, 'width' => 160],
                    ['key' => 'model', 'label' => '型号/规格', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 170],
                    ['key' => 'composition', 'label' => '组成说明', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 200],
                    $qty, $unit, $supplier, $price, $notes,
                ],
            ],
            'auxiliary' => [
                'label' => '辅料',
                'family' => 'generic',
                'description' => '生产辅料：胶水、锡膏、助焊剂、清洁剂、扎带等，按用量与单位核算',
                'fields' => [
                    $lineNo,
                    ['key' => 'name', 'label' => '名称', 'type' => 'text', 'source' => 'material', 'editable' => true, 'width' => 170],
                    ['key' => 'spec', 'label' => '规格型号', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 180],
                    ['key' => 'brand', 'label' => '品牌', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 110],
                    $qty, $unit, $supplier, $price, $notes,
                ],
            ],
            'packaging' => [
                'label' => '包装料',
                'family' => 'generic',
                'description' => '包装材料：纸箱、珍珠棉、PE 袋、吸塑、标签，含印刷内容',
                'fields' => [
                    $lineNo,
                    ['key' => 'name', 'label' => '名称', 'type' => 'text', 'source' => 'material', 'editable' => true, 'width' => 170],
                    ['key' => 'spec', 'label' => '规格/尺寸', 'type' => 'text', 'source' => 'core', 'editable' => true, 'width' => 180],
                    ['key' => 'material', 'label' => '材质', 'type' => 'select', 'source' => 'attr', 'editable' => true, 'width' => 130, 'options' => [
                        '瓦楞纸箱' => '瓦楞纸箱', '彩盒' => '彩盒', '珍珠棉' => '珍珠棉', 'PE袋' => 'PE袋',
                        '吸塑' => '吸塑', '胶袋' => '胶袋', '标签' => '标签', '其他' => '其他',
                    ]],
                    ['key' => 'print_content', 'label' => '印刷内容', 'type' => 'text', 'source' => 'attr', 'editable' => true, 'width' => 180],
                    $qty, $unit, $supplier, $price, $notes,
                ],
            ],
        ];
    }

    public static function fieldsFor(string $category): array
    {
        return self::fields()[$category]['fields'] ?? [];
    }

    public static function label(string $category): string
    {
        return self::CATEGORY_LABELS[$category] ?? $category;
    }

    /** 可编辑列：新增/编辑表单按这些列渲染。 */
    public static function writableFields(string $category): array
    {
        return array_values(array_filter(
            self::fieldsFor($category),
            fn (array $field): bool => ($field['source'] ?? '') !== 'material' && ($field['editable'] ?? false) !== false
                && ! in_array($field['key'], ['line_no'], true)
        ));
    }

    /** 6 大类 / 中类 / 小类目录（与分类管理页、导入归类共用）。 */
    public static function catalog(): array
    {
        return [
            ['EL', '电子类', [
                ['01', '电阻', [['01', '贴片电阻'], ['02', '插件电阻'], ['03', '排阻'], ['04', '热敏电阻']]],
                ['02', '电容', [['01', '贴片电容'], ['02', '瓷片电容'], ['03', '薄膜电容'], ['04', '钽电容'], ['05', '电解电容'], ['06', '安规电容']]],
                ['03', '电感/磁珠', [['01', '功率电感'], ['02', '共模电感'], ['03', '磁珠']]],
                ['04', '二极管', [['01', '整流二极管'], ['02', '肖特基'], ['03', '稳压二极管'], ['04', 'TVS'], ['05', 'LED']]],
                ['05', '三极管/MOS', [['01', '三极管'], ['02', 'N-MOS'], ['03', 'P-MOS'], ['04', 'IGBT']]],
                ['06', '集成电路', [['01', '电源 IC'], ['02', 'MCU'], ['03', '驱动 IC'], ['04', '协议芯片']]],
                ['07', '晶振/时钟', [['01', '无源晶振'], ['02', '有源晶振']]],
                ['08', '连接器', [['01', 'USB'], ['02', 'Type-C'], ['03', '排针排母'], ['04', 'FPC'], ['05', 'DC 座']]],
                ['09', '开关/保险丝', [['01', '轻触开关'], ['02', '拨动开关'], ['03', '保险丝'], ['04', '保险电阻']]],
                ['10', 'PCB 光板', [['01', '单面板'], ['02', '双面板'], ['03', '多层板']]],
                ['11', '线材', [['01', '内部线'], ['02', '电源线'], ['03', '排线']]],
            ]],
            ['PL', '塑胶类', [
                ['01', '面壳/前盖', [['01', '面壳'], ['02', '前盖'], ['03', '中框']]],
                ['02', '后盖/底壳', [['01', '后盖'], ['02', '底壳'], ['03', '电池盖']]],
                ['03', '按键', [['01', '电源键'], ['02', '组合键'], ['03', '侧键']]],
                ['04', '支架/固定件', [['01', '机芯架'], ['02', 'PCB 支架'], ['03', '胶柱'], ['04', '卡扣']]],
                ['05', '光学件', [['01', '镜片'], ['02', '导光板'], ['03', '灯罩']]],
                ['06', '套管/装饰', [['01', '热缩管'], ['02', '装饰圈'], ['03', '胶塞'], ['04', '脚垫']]],
            ]],
            ['HW', '五金类', [
                ['01', '钣金/后板/底盖', [['01', '后板'], ['02', '底盖'], ['03', '顶盖']]],
                ['02', '散热件', [['01', '铝挤散热器'], ['02', '冲压散热片'], ['03', '导热垫']]],
                ['03', '紧固件', [['01', '机丝'], ['02', '自攻螺丝'], ['03', '螺母'], ['04', '垫片']]],
                ['04', '铜柱/支柱', [['01', '六角铜柱'], ['02', '圆支柱']]],
                ['05', '弹簧/弹片', [['01', '电池弹簧'], ['02', '接地弹片']]],
                ['06', '金属装饰件', []],
            ]],
            ['AS', '部件类', [
                ['01', 'PCBA 组件', [['01', '主板'], ['02', '副板'], ['03', '控制板']]],
                ['02', '电源模组', [['01', '适配器'], ['02', '充电模块']]],
                ['03', '线束组件', [['01', '内部线束'], ['02', '外接线束']]],
                ['04', '半成品/整机', [['01', '半成品'], ['02', '整机']]],
            ]],
            ['AX', '辅料类', [
                ['01', '锡膏/焊料', [['01', '锡膏'], ['02', '锡线'], ['03', '助焊剂']]],
                ['02', '胶粘剂', [['01', 'UV 胶'], ['02', '硅胶'], ['03', '快干胶']]],
                ['03', '清洁/防护', [['01', '酒精'], ['02', '清洗剂'], ['03', '无尘布']]],
                ['04', '粘贴/缓冲', [['01', '双面胶'], ['02', '泡棉'], ['03', '保护膜']]],
                ['05', '扎带/线扣', [['01', '尼龙扎带'], ['02', '线扣']]],
            ]],
            ['PK', '包装类', [
                ['01', '彩盒', [['01', '彩盒'], ['02', '内盒']]],
                ['02', '说明书/卡片', [['01', '说明书'], ['02', '保修卡'], ['03', '合格证']]],
                ['03', '标签/贴纸', [['01', '铭牌'], ['02', '条码贴'], ['03', '警示贴']]],
                ['04', '吸塑/内衬', [['01', '吸塑'], ['02', 'EVA'], ['03', '纸托']]],
                ['05', '纸箱/刀卡', [['01', '外箱'], ['02', '刀卡'], ['03', '隔板']]],
                ['06', '胶袋', [['01', 'PE 袋'], ['02', '气泡袋'], ['03', '防静电袋']]],
            ]],
        ];
    }

    /**
     * 导入时按名称/规格/封装/料号关键字猜小类；命中即用，猜不到落大类默认。
     * 规则自上而下匹配，key 为小类路径（MAJOR/中类/小类），value 为关键字。
     */
    public static function rules(): array
    {
        return [
            // 电子料
            'EL/01/01' => ['贴片电阻', 'res', 'smd resistor', '0402', '0603', '0805', '1206'],
            'EL/01/02' => ['插件电阻', 'axial', '金属膜电阻'],
            'EL/02/01' => ['贴片电容', 'mlcc', 'cap', '0402', '0603', '0805'],
            'EL/02/05' => ['电解电容', 'electrolytic', 'ecap'],
            'EL/02/04' => ['钽电容', 'tantalum'],
            'EL/03/01' => ['功率电感', 'inductor', 'power inductor', 'uH'],
            'EL/03/03' => ['磁珠', 'ferrite bead', 'bead'],
            'EL/04/02' => ['肖特基', 'schottky', 'ss34', 'ss54', 'mbr'],
            'EL/04/01' => ['整流二极管', 'rectifier', '1n4007', 'diode'],
            'EL/04/04' => ['tvs', 'esd'],
            'EL/04/05' => ['led', '发光二极管'],
            'EL/05/02' => ['n-mos', 'nmos', 'n沟道'],
            'EL/05/03' => ['p-mos', 'pmos', 'p沟道'],
            'EL/05/01' => ['三极管', 'transistor', 's8050', 's8550'],
            'EL/06/01' => ['电源 ic', 'buck', 'boost', 'ldo', 'regulator', 'tps', 'mp2', 'lm2596'],
            'EL/06/02' => ['mcu', '单片机', 'stm32', 'gd32', 'esp32'],
            'EL/06/03' => ['驱动 ic', 'driver', 'gate driver'],
            'EL/07/01' => ['晶振', 'crystal', 'xtal'],
            'EL/08/02' => ['type-c', 'typec', 'usb-c'],
            'EL/08/01' => ['usb', 'micro usb'],
            'EL/08/03' => ['排针', '排母', 'header', 'pin header'],
            'EL/08/04' => ['fpc', 'ffc'],
            'EL/09/01' => ['轻触开关', 'tact switch', 'button'],
            'EL/09/03' => ['保险丝', 'fuse'],
            'EL/10/02' => ['pcb', '双面板', 'fr4'],
            'EL/11/01' => ['内部线', 'wire', 'awg'],
            // 塑胶料
            'PL/01/01' => ['面壳', 'front housing', 'upper housing', 'front cover', '上壳'],
            'PL/02/02' => ['底壳', 'bottom cover', 'lower housing', '下壳'],
            'PL/01/02' => ['前盖', 'front bezel'],
            'PL/03/01' => ['电源键', 'power button'],
            'PL/04/02' => ['pcb 支架', 'bracket'],
            'PL/05/02' => ['导光板', 'light guide'],
            'PL/05/01' => ['镜片', 'lens'],
            'PL/06/04' => ['脚垫', 'foot pad'],
            'PL/06/01' => ['热缩管', 'heat shrink'],
            // 五金料
            'HW/01/01' => ['后板', 'rear panel', 'back plate'],
            'HW/02/01' => ['铝挤散热器', 'heatsink', 'heat sink', '散热器'],
            'HW/02/03' => ['导热垫', 'thermal pad'],
            'HW/03/01' => ['机牙螺丝', 'machine screw', 'm3'],
            'HW/03/02' => ['自攻螺丝', 'self-tapping', 'self tapping'],
            'HW/04/01' => ['六角铜柱', 'standoff', '铜柱'],
            'HW/05/01' => ['电池弹簧', 'battery spring'],
            'HW/05/02' => ['接地弹片', 'grounding clip'],
            // 部件料
            'AS/01/01' => ['pcba', '主板', 'main board'],
            'AS/01/03' => ['控制板', 'control board'],
            'AS/02/01' => ['适配器', 'adapter'],
            'AS/04/02' => ['整机', 'finished goods'],
            // 辅料
            'AX/01/01' => ['锡膏', 'solder paste'],
            'AX/01/02' => ['锡线', 'solder wire'],
            'AX/01/03' => ['助焊剂', 'flux'],
            'AX/02/02' => ['硅胶', 'silicone'],
            'AX/02/01' => ['uv 胶', 'uv glue'],
            'AX/03/03' => ['无尘布', 'cleanroom wiper'],
            'AX/04/01' => ['双面胶', 'double sided tape'],
            'AX/05/01' => ['扎带', 'cable tie', 'zip tie'],
            // 包装
            'PK/01/01' => ['彩盒', 'color box', 'gift box'],
            'PK/02/01' => ['说明书', 'manual', 'user guide'],
            'PK/03/01' => ['铭牌', 'nameplate', 'label'],
            'PK/04/01' => ['吸塑', 'blister'],
            'PK/05/01' => ['外箱', 'carton', 'outer box'],
            'PK/06/01' => ['pe 袋', 'pe bag', 'poly bag'],
        ];
    }

    /**
     * 自动归类：返回小类路径；猜不到返回 null（调用方落大类默认中类）。
     */
    public static function classify(string $category, ?string $name, ?string $spec = null, ?string $footprint = null, ?string $mpn = null): ?string
    {
        $major = self::MAJOR_BY_CATEGORY[$category] ?? null;
        if (! $major) {
            return null;
        }

        $haystack = mb_strtolower(trim(implode(' ', array_filter([
            (string) $name, (string) $spec, (string) $footprint, (string) $mpn,
        ]))));

        if ($haystack === '') {
            return null;
        }

        foreach (self::rules() as $path => $keywords) {
            if (! str_starts_with($path, $major . '/')) {
                continue;
            }
            foreach ($keywords as $keyword) {
                if ($keyword !== '' && str_contains($haystack, mb_strtolower($keyword))) {
                    return $path;
                }
            }
        }

        return null;
    }

    /** 某大类下的分类下拉：path => 显示名。 */
    public static function subcategoryOptions(string $category): array
    {
        $major = self::MAJOR_BY_CATEGORY[$category] ?? null;
        $options = [];

        foreach (self::catalog() as [$code, $majorName, $mids]) {
            if ($code !== $major) {
                continue;
            }
            foreach ($mids as [$midCode, $midName, $smalls]) {
                if ($smalls === []) {
                    $options["{$code}/{$midCode}"] = $midName;
                    continue;
                }
                foreach ($smalls as [$smallCode, $smallName]) {
                    $options["{$code}/{$midCode}/{$smallCode}"] = "{$midName} / {$smallName}";
                }
            }
        }

        return $options;
    }

    /**
     * 导入列档案：canonical 字段 => 列名别名；signature 用于猜来源工具。
     * family = eda（电子料）/ cad（塑胶、五金）/ generic（其余）。
     */
    public static function profiles(string $family = 'eda'): array
    {
        $generic = [
            'generic' => [
                'label' => '通用表格',
                'signature' => [],
                'columns' => self::genericColumns(),
            ],
        ];

        if ($family === 'eda') {
            return $generic + [
                'altium' => [
                    'label' => 'Altium Designer',
                    'signature' => ['Comment' => 3, 'Footprint' => 3, 'Designator' => 3, 'LibRef' => 2],
                    'columns' => self::genericColumns() + [
                        'designator' => ['Designator', 'Designators', '位号'],
                        'value' => ['Comment', 'Value', '名称/值'],
                        'footprint' => ['Footprint', '封装'],
                        'library_ref' => ['LibRef', 'Library Reference'],
                        'sheet_name' => ['Sheet Name', 'Sheet', '原理图页'],
                        'device_type' => ['Part Type', '器件类型'],
                    ],
                ],
                'kicad' => [
                    'label' => 'KiCad',
                    'signature' => ['Ref' => 3, 'Value' => 3, 'Footprint' => 3, 'Datasheet' => 2],
                    'columns' => self::genericColumns() + [
                        'designator' => ['Ref', 'Reference', 'References'],
                        'value' => ['Value'],
                        'footprint' => ['Footprint'],
                        'datasheet' => ['Datasheet', 'Datasheet Link'],
                        'mpn' => ['MPN', 'Manufacturer Part Number'],
                    ],
                ],
                'orcad' => [
                    'label' => 'OrCAD / Allegro',
                    'signature' => ['Reference' => 3, 'Part Number' => 2, 'Value' => 2, 'PCB Footprint' => 2],
                    'columns' => self::genericColumns() + [
                        'designator' => ['Reference', 'RefDes'],
                        'value' => ['Value'],
                        'footprint' => ['PCB Footprint', 'Footprint'],
                        'mpn' => ['Part Number', 'MPN'],
                    ],
                ],
                'pads' => [
                    'label' => 'PADS',
                    'signature' => ['Part Type' => 3, 'Ref Des' => 3, 'Value' => 2],
                    'columns' => self::genericColumns() + [
                        'designator' => ['Ref Des', 'Reference'],
                        'value' => ['Value'],
                        'device_type' => ['Part Type'],
                        'footprint' => ['PCB Decal', 'Footprint'],
                    ],
                ],
                'lcsc' => [
                    'label' => '立创EDA',
                    'signature' => ['立创编号' => 3, '供应商编号' => 3, '器件位号' => 2],
                    'columns' => self::genericColumns() + [
                        'designator' => ['器件位号', '位号', 'Designator'],
                        'value' => ['器件名称', 'Value', '名称'],
                        'spec' => ['器件参数', '描述', 'Comment'],
                        'footprint' => ['封装', 'Footprint'],
                        'mpn' => ['制造商编号', 'MPN'],
                        'manufacturer' => ['制造商', 'Manufacturer'],
                        'spn' => ['供应商编号', '立创编号'],
                    ],
                ],
                'xpedition' => [
                    'label' => 'Xpedition',
                    'signature' => ['RefDes' => 3, 'Part Number' => 2, 'Cell Name' => 2],
                    'columns' => self::genericColumns() + [
                        'designator' => ['RefDes', 'Reference Designator'],
                        'footprint' => ['Cell Name', 'Footprint'],
                        'mpn' => ['Part Number'],
                    ],
                ],
            ];
        }

        if ($family === 'cad') {
            return $generic + [
                'solidworks' => [
                    'label' => 'SolidWorks',
                    'signature' => ['零件号' => 3, '材料' => 2, '描述' => 2, '文件名称' => 2],
                    'columns' => self::cadColumns(),
                ],
                'creo' => [
                    'label' => 'PTC Creo',
                    'signature' => ['PART NUMBER' => 3, 'DESCRIPTION' => 3, 'MATERIAL' => 2],
                    'columns' => self::cadColumns() + [
                        'part_number' => ['PART NUMBER', 'PART NO', '零件号'],
                        'name' => ['PART NAME', 'NAME', '名称'],
                        'spec' => ['DESCRIPTION', '描述'],
                        'material' => ['MATERIAL', '材料'],
                    ],
                ],
                'nx' => [
                    'label' => 'Siemens NX',
                    'signature' => ['部件号' => 3, '部件名称' => 3, '材料' => 2],
                    'columns' => self::cadColumns() + [
                        'part_number' => ['部件号', 'PART NUMBER'],
                        'name' => ['部件名称', 'NAME'],
                        'material' => ['材料', 'MATERIAL'],
                    ],
                ],
                'inventor' => [
                    'label' => 'Autodesk Inventor',
                    'signature' => ['零件代号' => 3, '零件名称' => 3, '材料' => 2],
                    'columns' => self::cadColumns() + [
                        'part_number' => ['零件代号', 'PART NUMBER'],
                        'name' => ['零件名称', 'NAME'],
                        'material' => ['材料', 'MATERIAL'],
                    ],
                ],
                'autocad' => [
                    'label' => 'AutoCAD',
                    'signature' => ['图号' => 3, '名称' => 2, '材料' => 2],
                    'columns' => self::cadColumns(),
                ],
            ];
        }

        return $generic;
    }

    protected static function genericColumns(): array
    {
        return [
            'designator' => ['Designator', 'Designators', 'RefDes', 'Ref', 'Reference', '位号', '器件位号'],
            'value' => ['Value', 'Comment', '名称/值', '器件名称'],
            'spec' => ['Description', 'Spec', '规格', '描述', '器件参数'],
            'footprint' => ['Footprint', 'Package', '封装'],
            'mpn' => ['MPN', 'Manufacturer Part Number', '制造商编号', '制造商料号'],
            'manufacturer' => ['Manufacturer', '制造商', '品牌'],
            'supplier' => ['Supplier', '供应商'],
            'spn' => ['SPN', 'Supplier Part Number', '供应商编号', '供应商料号'],
            'quantity' => ['Quantity', 'Qty', '数量', '用量'],
            'unit' => ['Unit', '单位'],
            'notes' => ['Notes', 'Note', 'Remark', '备注'],
            'datasheet' => ['Datasheet'],
            'mount_type' => ['Mount', '贴装方式'],
            'side' => ['Layer', 'Side', '装配面'],
        ];
    }

    protected static function cadColumns(): array
    {
        return [
            'part_number' => ['Part Number', 'PART NO', '零件号', '物料编码', '图号'],
            'name' => ['Name', 'Part Name', '名称', '零件名称'],
            'spec' => ['Description', '规格', '描述'],
            'drawing_no' => ['Drawing No', 'Drawing Number', '图号'],
            'revision' => ['Revision', 'Rev', '版本'],
            'material' => ['Material', '材料', '材质'],
            'color' => ['Color', '颜色'],
            'surface' => ['Surface', 'Surface Finish', '表面处理'],
            'thickness' => ['Thickness', '料厚'],
            'mold_no' => ['Mold No', 'Mould No', '模具号'],
            'cavity' => ['Cavity', '穴数'],
            'weight' => ['Weight', '单重'],
            'dimensions' => ['Dimensions', 'Size', '外形尺寸'],
            'tolerance' => ['Tolerance', '公差'],
            'process' => ['Process', '加工工艺'],
            'quantity' => ['Quantity', 'Qty', '数量'],
            'unit' => ['Unit', '单位'],
            'notes' => ['Notes', 'Remark', '备注'],
        ];
    }

    /** 规范化列名：忽略大小写、空格、下划线、短横线、点、斜杠与括号。 */
    public static function normalizeHeader(string $header): string
    {
        $header = mb_strtolower(trim($header));

        return (string) preg_replace('/[\s_\-\.,\/\\\\()（）\[\]{}"\']+/u', '', $header);
    }

    /**
     * 表头 → canonical 字段；额外返回未映射列（导入时原样存 attrs.extras）。
     *
     * @param  array<int,string>  $headers
     * @return array{mapping: array<string,string>, unmapped: array<int,string>, missing: array<int,string>, tool: string, tool_label: string}
     */
    public static function mapHeaders(array $headers, string $family = 'eda', ?string $tool = null): array
    {
        $profiles = self::profiles($family);
        $detected = $tool ?: self::detectTool($headers, $family);
        $profile = $profiles[$detected] ?? ($profiles['generic'] ?? []);
        $columns = (array) ($profile['columns'] ?? []);

        $byNormalized = [];
        foreach ($headers as $header) {
            $normalized = self::normalizeHeader((string) $header);
            if ($normalized !== '' && ! isset($byNormalized[$normalized])) {
                $byNormalized[$normalized] = (string) $header;
            }
        }

        $mapping = [];
        $used = [];
        foreach ($columns as $key => $aliases) {
            foreach ((array) $aliases as $alias) {
                $normalized = self::normalizeHeader((string) $alias);
                if (isset($byNormalized[$normalized])) {
                    $mapping[(string) $key] = $byNormalized[$normalized];
                    $used[$byNormalized[$normalized]] = true;
                    break;
                }
            }
        }

        $unmapped = array_values(array_filter(
            array_map('strval', $headers),
            fn (string $header): bool => $header !== '' && ! isset($used[$header])
        ));

        return [
            'mapping' => $mapping,
            'unmapped' => $unmapped,
            'missing' => array_values(array_diff(array_keys($columns), array_keys($mapping))),
            'tool' => $detected,
            'tool_label' => (string) ($profile['label'] ?? $detected),
        ];
    }

    /**
     * 猜来源工具：signature 命中打分，最高分胜出；都为 0 落 generic。
     *
     * @param  array<int,string>  $headers
     */
    public static function detectTool(array $headers, string $family = 'eda'): string
    {
        $normalized = array_values(array_filter(array_map([self::class, 'normalizeHeader'], $headers)));
        $best = ['tool' => 'generic', 'score' => 0];

        foreach (self::profiles($family) as $tool => $profile) {
            if ($tool === 'generic') {
                continue;
            }
            $score = 0;
            foreach ((array) ($profile['signature'] ?? []) as $needle => $weight) {
                if (in_array(self::normalizeHeader((string) $needle), $normalized, true)) {
                    $score += (int) $weight;
                }
            }
            if ($score > $best['score']) {
                $best = ['tool' => $tool, 'score' => $score];
            }
        }

        return $best['tool'];
    }

    public static function toolLabel(string $tool, string $family = 'eda'): string
    {
        return (string) (self::profiles($family)[$tool]['label'] ?? $tool);
    }

    /** 六类子表 tab 的角标数字用。 */
    public static function categoryCounts(iterable $lines): array
    {
        $counts = array_fill_keys(array_keys(self::CATEGORY_LABELS), 0);

        foreach ($lines as $line) {
            $category = $line->category ?: BomLine::CATEGORIES[0];
            if (isset($counts[$category])) {
                $counts[$category]++;
            }
        }

        return $counts;
    }
}
