<?php

namespace App\Modules\Shop\Http\Controllers\System;

use App\Modules\Shop\Http\Controllers\Controller;
use App\Modules\Shop\Services\System\PurgeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 垃圾数据清理：可清理项清单与一键清理入口（后台数据库维护域）。
 */
class PurgeController extends Controller
{
    public function __construct(private readonly PurgeService $purge)
    {
    }

    public function index(): View
    {
        return view('shop::system.purge.index', [
            'categories' => $this->purge->categories(),
        ]);
    }

    public function purge(): RedirectResponse
    {
        $deleted = $this->purge->purge();

        return redirect()
            ->route('shop.admin.purge.index')
            ->with('status', "清理完成，共删除 {$deleted['total']} 项可清理数据。");
    }
}
