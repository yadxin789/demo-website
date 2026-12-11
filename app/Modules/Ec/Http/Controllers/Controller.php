<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Support\EcWorkspace;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

abstract class Controller extends BaseController
{
    protected function db()
    {
        return DB::connection('ec');
    }

    protected function resourceIndex(string $title, array $columns, iterable $rows, string $routePrefix, ?string $detailRoute = null, ?string $editRoute = null): View
    {
        return view('ec::resource.index', compact('title', 'columns', 'rows', 'routePrefix', 'detailRoute', 'editRoute'));
    }

    protected function resourceShow(string $title, array $panels, iterable $items = [], array $itemColumns = [], ?string $itemRoute = null): View
    {
        return view('ec::resource.show', compact('title', 'panels', 'items', 'itemColumns', 'itemRoute'));
    }

    protected function ecLandingRoute($user): string
    {
        return EcWorkspace::homeRoute($user);
    }
}
