<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    public function index(): View
    {
        $tasks = $this->db()->table('sync_tasks')->join('shops', 'shops.id', '=', 'sync_tasks.shop_id')
            ->select('sync_tasks.*', 'shops.name AS shop_name')->orderBy('sync_tasks.id', 'desc')->get();
        $cursors = $this->db()->table('sync_cursors')->join('shops', 'shops.id', '=', 'sync_cursors.shop_id')
            ->select('sync_cursors.*', 'shops.name AS shop_name')->get();

        return view('ec::integration.index', compact('tasks', 'cursors'));
    }

    public function sync(Request $request): RedirectResponse
    {
        $shopId = (int) $request->input('shop_id') ?: array_key_first($this->db()->table('shops')->pluck('id', 'id')->toArray());
        $object = $request->input('object_type', 'order');

        $this->db()->table('sync_tasks')->insert([
            'shop_id' => $shopId, 'object_type' => $object, 'trigger' => 'manual', 'status' => 'success',
            'duration_ms' => random_int(80, 400), 'message' => '本地模拟同步完成，未访问外部平台',
            'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('ec.integration.index')->with('status', '本地模拟同步任务已记录');
    }
}
