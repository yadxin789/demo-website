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

    /**
     * 通用列表页。
     *
     * @param  array<int, array{key:string, label:string}>  $columns
     * @param  iterable|\Illuminate\Contracts\Pagination\LengthAwarePaginator  $rows
     * @param  array<int, array{label:string, route:string, method?:string, variant?:string, param?:string, confirm?:string}>  $rowActions
     */
    protected function resourceIndex(
        string $title,
        array $columns,
        iterable $rows,
        string $routePrefix,
        ?string $detailRoute = null,
        ?string $editRoute = null,
        array $rowActions = [],
        ?string $createRoute = null,
        string $createLabel = '新建',
        ?string $filterPartial = null,
        ?string $emptyText = null,
        array $filterData = []
    ): View {
        return view('ec::resource.index', compact(
            'title', 'columns', 'rows', 'routePrefix', 'detailRoute', 'editRoute',
            'rowActions', 'createRoute', 'createLabel', 'filterPartial', 'emptyText', 'filterData'
        ));
    }

    /**
     * 通用详情页。
     *
     * @param  array<int, array{label:string, value:mixed}>  $panels
     * @param  array<int, array{key:string, label:string}>  $itemColumns
     * @param  array<int, array{label:string, route:string, method?:string, variant?:string, confirm?:string}>  $actions
     */
    protected function resourceShow(
        string $title,
        array $panels,
        iterable $items = [],
        array $itemColumns = [],
        ?string $itemRoute = null,
        $recordId = null,
        array $actions = [],
        ?string $actionView = null,
        ?string $itemTitle = null,
        ?string $emptyText = null
    ): View {
        return view('ec::resource.show', compact(
            'title', 'panels', 'items', 'itemColumns', 'itemRoute', 'recordId',
            'actions', 'actionView', 'itemTitle', 'emptyText'
        ));
    }

    protected function ecLandingRoute($user): string
    {
        return EcWorkspace::homeRoute($user);
    }
}
