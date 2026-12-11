<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(): View
    {
        return view('ec::profile', ['user' => auth('ec')->user()]);
    }

    public function wecom(): View
    {
        return view('ec::profile.wecom', ['user' => auth('ec')->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = auth('ec')->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('ec.users', 'email')->ignore($user->id)],
        ], [], ['name' => '姓名', 'email' => '邮箱']);

        $user->forceFill($data)->save();

        return redirect()->route('ec.profile')->with('status', '个人资料已更新');
    }
}
