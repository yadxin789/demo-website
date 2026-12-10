<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class LandingController extends Controller
{
    public function show(): RedirectResponse
    {
        return Auth::guard('ec')->check()
            ? redirect()->route('ec.dashboard')
            : redirect()->route('ec.login');
    }
}
