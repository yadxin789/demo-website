<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BOM 2.0：在产品 BOM 工程（bom_headers/bom_lines）之上补齐工程化能力。
 *
 * - bom_headers 扩成"BOM 工程"：名称、责任人、目标产量、校验和、生效区间、归档时间
 * - bom_lines 扩成"六类子表明细"：六类归属、层级、位号 JSON、扩展属性、损耗/准备量/取整、单价
 * - 新增：替代料组、阶梯报价、ECN、版本快照、文档、分类目录、编码规则、设置、模板 DSL
 *
 * 全部使用 erp 连接；列新增前先做存在性判断，重复执行不会报错。
 */
return new class extends Migration
{
    protected $connection = 'erp';

    public function up(): void
    {
        $this->extendHeaders();
        $this->extendLines();
        $this->createAlternates();
        $this->createQuoteTiers();
        $this->createEcn();
        $this->createSnapshots();
        $this->createDocuments();
        $this->createCatalogAndSettings();
    }

    protected function extendHeaders(): void
    {
        Schema::connection('erp')->table('bom_headers', function (Blueprint $table): void {
            if (! Schema::connection('erp')->hasColumn('bom_headers', 'name')) {
                $table->string('name', 128)->nullable()->comment('BOM 工程名称');
            }
            if (! Schema::connection('erp')->hasColumn('bom_headers', 'owner_id')) {
                $table->unsignedBigInteger('owner_id')->nullable()->comment('工程负责人');
            }
            if (! Schema::connection('erp')->hasColumn('bom_headers', 'target_qty')) {
                $table->decimal('target_qty', 14, 4)->default(1)->comment('成本核算目标产量');
            }
            if (! Schema::connection('erp')->hasColumn('bom_headers', 'validated_at')) {
                $table->timestamp('validated_at')->nullable()->comment('最近一次校验通过时间');
            }
            if (! Schema::connection('erp')->hasColumn('bom_headers', 'checksum')) {
                $table->string('checksum', 64)->nullable()->comment('条目校验和');
            }
            if (! Schema::connection('erp')->hasColumn('bom_headers', 'effective_from')) {
                $table->date('effective_from')->nullable()->comment('生效开始');
            }
            if (! Schema::connection('erp')->hasColumn('bom_headers', 'effective_to')) {
                $table->date('effective_to')->nullable()->comment('生效截止');
            }
            if (! Schema::connection('erp')->hasColumn('bom_headers', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->comment('归档时间');
            }
        });
    }

    protected function extendLines(): void
    {
        Schema::connection('erp')->table('bom_lines', function (Blueprint $table): void {
            $columns = [
                'category' => fn () => $table->string('category', 20)->default('electronic')->comment('六类子表'),
                'subcategory' => fn () => $table->string('subcategory', 64)->nullable()->comment('分类路径 HW/01/01'),
                'parent_id' => fn () => $table->unsignedBigInteger('parent_id')->nullable()->comment('父条目 ID'),
                'level' => fn () => $table->unsignedTinyInteger('level')->default(1)->comment('层级'),
                'path' => fn () => $table->string('path', 255)->nullable()->comment('层级路径'),
                'line_no' => fn () => $table->unsignedInteger('line_no')->nullable()->comment('行号'),
                'designators' => fn () => $table->json('designators')->nullable()->comment('位号数组'),
                'attrs' => fn () => $table->json('attrs')->nullable()->comment('扩展列'),
                'value' => fn () => $table->string('value', 191)->nullable()->comment('名称/值'),
                'footprint' => fn () => $table->string('footprint', 191)->nullable()->comment('封装'),
                'spec' => fn () => $table->string('spec', 255)->nullable()->comment('规格/描述'),
                'datasheet' => fn () => $table->string('datasheet', 191)->nullable()->comment('数据手册'),
                'device_type' => fn () => $table->string('device_type', 128)->nullable()->comment('器件类型'),
                'library_ref' => fn () => $table->string('library_ref', 191)->nullable()->comment('库参考'),
                'sheet_name' => fn () => $table->string('sheet_name', 128)->nullable()->comment('原理图页'),
                'side' => fn () => $table->string('side', 16)->nullable()->comment('装配面'),
                'mount_type' => fn () => $table->string('mount_type', 16)->nullable()->comment('贴装方式'),
                'alt_mpn' => fn () => $table->string('alt_mpn', 191)->nullable()->comment('第二料号'),
                'supplier2' => fn () => $table->string('supplier2', 191)->nullable()->comment('第二供应商'),
                'spn2' => fn () => $table->string('spn2', 191)->nullable()->comment('第二供应商料号'),
                'unit_price' => fn () => $table->decimal('unit_price', 14, 4)->nullable()->comment('行级单价'),
                'source_tool' => fn () => $table->string('source_tool', 64)->nullable()->comment('导入来源工具'),
                'flags' => fn () => $table->json('flags')->nullable()->comment('条目属性标记'),
                'is_critical' => fn () => $table->boolean('is_critical')->default(false)->comment('关键件'),
                'setup_quantity' => fn () => $table->decimal('setup_quantity', 14, 4)->default(0)->comment('准备量'),
                'rounding_multiple' => fn () => $table->decimal('rounding_multiple', 14, 4)->default(1)->comment('取整倍数'),
                'piece_count' => fn () => $table->decimal('piece_count', 14, 4)->nullable()->comment('裁切件数'),
                'notes' => fn () => $table->text('notes')->nullable()->comment('行备注'),
            ];

            foreach ($columns as $name => $definition) {
                if (! Schema::connection('erp')->hasColumn('bom_lines', $name)) {
                    $definition();
                }
            }
        });
    }

    protected function createAlternates(): void
    {
        if (! Schema::connection('erp')->hasTable('bom_alternate_groups')) {
            Schema::connection('erp')->create('bom_alternate_groups', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('bom_header_id')->comment('所属工程');
                $table->unsignedBigInteger('material_id')->nullable()->comment('主物料');
                $table->string('title', 128)->nullable()->comment('替代组名称');
                $table->string('note', 255)->nullable();
                $table->timestamps();
                $table->index(['bom_header_id', 'material_id'], 'bom_alt_groups_idx');
            });
        }

        if (! Schema::connection('erp')->hasTable('bom_alternate_items')) {
            Schema::connection('erp')->create('bom_alternate_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('group_id');
                $table->unsignedBigInteger('material_id')->nullable();
                $table->string('mpn', 191)->nullable()->comment('外部型号');
                $table->boolean('is_primary')->default(false)->comment('主料标记');
                $table->string('level', 16)->default('full')->comment('替代等级 full/limited');
                $table->unsignedInteger('priority')->default(1);
                $table->string('condition', 255)->nullable()->comment('适用条件');
                $table->string('review_note', 255)->nullable()->comment('评审记录');
                $table->timestamps();
                $table->index(['group_id', 'priority'], 'bom_alt_items_idx');
            });
        }
    }

    protected function createQuoteTiers(): void
    {
        if (Schema::connection('erp')->hasTable('bom_quote_tiers')) {
            return;
        }

        Schema::connection('erp')->create('bom_quote_tiers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('material_id')->nullable();
            $table->string('part_number', 191)->nullable()->comment('外部/询价料号');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('spn', 191)->nullable()->comment('供应商料号');
            $table->decimal('moq', 14, 4)->default(1)->comment('最小起订量');
            $table->decimal('unit_price', 14, 6)->default(0)->comment('单价');
            $table->string('currency', 8)->default('CNY');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
            $table->index(['material_id', 'moq'], 'bom_quote_tiers_material_idx');
        });
    }

    protected function createEcn(): void
    {
        if (Schema::connection('erp')->hasTable('bom_ecn_records')) {
            return;
        }

        Schema::connection('erp')->create('bom_ecn_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bom_header_id');
            $table->string('code', 32)->comment('ECN 编号');
            $table->string('change_type', 32)->default('modify')->comment('add/remove/modify/replace');
            $table->text('content')->comment('变更内容');
            $table->text('reason')->nullable()->comment('变更原因');
            $table->string('status', 16)->default('draft')->comment('draft/pending/approved/rejected/effective');
            $table->string('effective_mode', 16)->default('immediate')->comment('immediate/date/batch');
            $table->date('effective_date')->nullable();
            $table->string('batch_no', 64)->nullable()->comment('批次号');
            $table->text('impact')->nullable()->comment('影响评估');
            $table->text('disposal')->nullable()->comment('旧料处置意见');
            $table->unsignedBigInteger('approver_id')->nullable();
            $table->string('approval_note', 255)->nullable();
            $table->string('affected_version', 32)->nullable();
            $table->unsignedBigInteger('snapshot_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamps();
            $table->index(['bom_header_id', 'status'], 'bom_ecn_header_idx');
        });
    }

    protected function createSnapshots(): void
    {
        if (Schema::connection('erp')->hasTable('bom_snapshots')) {
            return;
        }

        Schema::connection('erp')->create('bom_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bom_header_id');
            $table->string('version', 64);
            $table->string('checksum', 64)->nullable();
            $table->string('items_hash', 64)->nullable();
            $table->json('meta')->nullable();
            $table->boolean('is_readonly')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['bom_header_id', 'version'], 'bom_snapshots_header_idx');
        });
    }

    protected function createDocuments(): void
    {
        if (Schema::connection('erp')->hasTable('bom_documents')) {
            return;
        }

        Schema::connection('erp')->create('bom_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bom_header_id')->nullable();
            $table->unsignedBigInteger('bom_line_id')->nullable();
            $table->unsignedBigInteger('material_id')->nullable();
            $table->string('category', 24)->default('drawing')->comment('spec/drawing/cert/test/other');
            $table->string('title', 191);
            $table->string('doc_version', 32)->nullable();
            $table->string('file_path', 255);
            $table->string('original_name', 191);
            $table->string('mime', 64)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('confidentiality', 16)->default('normal')->comment('normal/confidential/secret');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->boolean('is_void')->default(false);
            $table->timestamps();
            $table->index(['bom_header_id', 'category'], 'bom_documents_header_idx');
        });
    }

    protected function createCatalogAndSettings(): void
    {
        if (! Schema::connection('erp')->hasTable('bom_categories')) {
            Schema::connection('erp')->create('bom_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('major_code', 8);
                $table->string('major_name', 32);
                $table->string('mid_code', 8)->nullable();
                $table->string('mid_name', 64)->nullable();
                $table->string('small_code', 8)->nullable();
                $table->string('small_name', 64)->nullable();
                $table->string('path', 64)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_custom')->default(false);
                $table->timestamps();
                $table->index(['major_code', 'path'], 'bom_categories_major_idx');
            });
        }

        if (! Schema::connection('erp')->hasTable('bom_code_rules')) {
            Schema::connection('erp')->create('bom_code_rules', function (Blueprint $table): void {
                $table->id();
                $table->string('major_code', 8);
                $table->string('prefix', 16);
                $table->unsignedTinyInteger('digits')->default(6);
                $table->unsignedInteger('next_seq')->default(1);
                $table->string('sample', 64)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::connection('erp')->hasTable('bom_settings')) {
            Schema::connection('erp')->create('bom_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 64)->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::connection('erp')->hasTable('bom_templates')) {
            Schema::connection('erp')->create('bom_templates', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 128);
                $table->string('category_key', 64)->nullable();
                $table->string('version', 16)->default('1.0.0');
                $table->json('schema')->nullable();
                $table->json('meta')->nullable();
                $table->boolean('is_builtin')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'bom_templates', 'bom_settings', 'bom_code_rules', 'bom_categories',
            'bom_documents', 'bom_snapshots', 'bom_ecn_records', 'bom_quote_tiers',
            'bom_alternate_items', 'bom_alternate_groups',
        ] as $table) {
            Schema::connection('erp')->dropIfExists($table);
        }
    }
};
