<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Auth;

class LandingController extends Controller
{
    public function show(): View|RedirectResponse
    {
        $user = Auth::guard('ec')->user();

        if (! $user) {
            return view('ec::landing');
        }

        return redirect()->route($this->ecLandingRoute($user));
    }
}
