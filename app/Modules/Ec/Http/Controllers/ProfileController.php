<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(): View
    {
        return view('ec::profile');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
        ]);

        $user = auth('ec')->user();
        $update = ['name' => $data['name']];
        if (! empty($data['password'])) {
            $update['password'] = $data['password'];
        }

        $this->db()->table('users')->where('id', $user->id)->update($update + ['updated_at' => now()]);
        return redirect()->route('ec.profile')->with('status', '个人资料已更新');
    }
}
