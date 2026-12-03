<?php

declare(strict_types=1);

namespace App\Modules\Mes\Services;

use App\Modules\Mes\Models\Bom;
use App\Modules\Mes\Models\Routing;
use App\Modules\Mes\Models\SopDocument;
use App\Modules\Mes\Models\UserSkill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 主数据回收站（MES P1-07）。
 *
 * 只接管已启用软删除的四类主数据：BOM、工艺路线、SOP、人员持证。
 * 恢复时连同子行一起恢复；彻底删除必须由后台二次确认，先写审计再物理删除。
 */
class RecycleBinService
{
    /** @return array<string, array<string, mixed>> */
    public function types(): array
    {
        return [
            'bom' => [
                'label' => 'BOM',
                'model' => Bom::class,
                'with' => ['product:id,code,name'],
                'children' => ['lines'],
                'title' => fn (Bom $bom) => $bom->code.' '.($bom->product?->name ?? ''),
                'subtitle' => fn (Bom $bom) => '版本 '.$bom->version.' · '.($bom->product?->code ?? '—'),
            ],
            'routing' => [
                'label' => '工艺路线',
                'model' => Routing::class,
                'with' => ['product:id,code,name'],
                'children' => ['operations'],
                'title' => fn (Routing $routing) => $routing->code.' '.($routing->product?->name ?? ''),
                'subtitle' => fn (Routing $routing) => '版本 '.$routing->version.' · '.($routing->product?->code ?? '—'),
            ],
            'sop' => [
                'label' => 'SOP',
                'model' => SopDocument::class,
                'with' => ['operation:id,routing_id,op_no,op_name'],
                'children' => [],
                'title' => fn (SopDocument $sop) => $sop->code.' '.$sop->title,
                'subtitle' => fn (SopDocument $sop) => '版本 '.$sop->version.' · 工序 '.($sop->operation?->op_no ?? '—'),
            ],
            'certification' => [
                'label' => '人员持证',
                'model' => UserSkill::class,
                'with' => ['user:id,name', 'skill:id,code,name'],
                'children' => [],
                'title' => fn (UserSkill $skill) => ($skill->user?->name ?? '—').' · '.($skill->skill?->name ?? '技能'),
                'subtitle' => fn (UserSkill $skill) => '等级 '.$skill->levelLabel().' · 证书 '.($skill->certificate_no ?: '—'),
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function items(): array
    {
        $rows = [];

        foreach ($this->types() as $type => $config) {
            /** @var class-string<Model> $class */
            $class = $config['model'];
            $records = $class::onlyTrashed()->with($config['with'])->orderByDesc('deleted_at')->limit(50)->get();

            foreach ($records as $record) {
                $rows[] = [
                    'type' => $type,
                    'type_label' => $config['label'],
                    'id' => $record->getKey(),
                    'title' => (string) $config['title']($record),
                    'subtitle' => (string) $config['subtitle']($record),
                    'deleted_at' => $record->deleted_at?->format('Y-m-d H:i:s'),
                ];
            }
        }

        usort($rows, fn ($a, $b) => strcmp((string) $b['deleted_at'], (string) $a['deleted_at']));

        return $rows;
    }

    /** @return array<string, int> */
    public function stats(): array
    {
        $stats = ['total' => 0];

        foreach ($this->types() as $type => $config) {
            /** @var class-string<Model> $class */
            $class = $config['model'];
            $count = $class::onlyTrashed()->count();
            $stats[$type] = $count;
            $stats['total'] += $count;
        }

        return $stats;
    }

    public function label(string $type, int $id): string
    {
        $config = $this->types()[$type];
        /** @var class-string<Model> $class */
        $class = $config['model'];
        $record = $class::onlyTrashed()->with($config['with'])->findOrFail($id);

        return (string) $config['title']($record);
    }

    public function restore(string $type, int $id): string
    {
        $config = $this->types()[$type];
        /** @var class-string<Model> $class */
        $class = $config['model'];

        return DB::connection('mes')->transaction(function () use ($class, $config, $id) {
            $record = $class::onlyTrashed()->with($config['with'])->findOrFail($id);
            $label = (string) $config['title']($record);

            foreach ($config['children'] as $relation) {
                $record->{$relation}()->withTrashed()->restore();
            }
            $record->restore();

            return $label;
        });
    }

    public function forceDelete(string $type, int $id): string
    {
        $config = $this->types()[$type];
        /** @var class-string<Model> $class */
        $class = $config['model'];

        return DB::connection('mes')->transaction(function () use ($class, $config, $id) {
            $record = $class::onlyTrashed()->findOrFail($id);
            $label = (string) $config['title']($record);

            foreach ($config['children'] as $relation) {
                $record->{$relation}()->withTrashed()->forceDelete();
            }

            if ($record instanceof SopDocument && $record->hasFile()) {
                Storage::disk('local')->delete($record->file_path);
            }

            $record->forceDelete();

            return $label;
        });
    }
}
