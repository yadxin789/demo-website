<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Services\EcDashboardService;
use App\Modules\Ec\Support\EcWorkspace;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly EcDashboardService $dashboard)
    {
    }

    public function index(): View
    {
        $user = auth('ec')->user();
        $role = EcWorkspace::role($user);
        $data = $this->dashboard->build($role);

        return view('ec::dashboard.index', [
            'roleLabel' => EcWorkspace::label($role),
            'cards' => $data['cards'],
            'charts' => $data['charts'],
        ]);
    }
}
