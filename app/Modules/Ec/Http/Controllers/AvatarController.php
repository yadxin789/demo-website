<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class AvatarController extends Controller
{
    public function show(): View
    {
        return view('ec::profile.avatar', ['user' => auth('ec')->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpeg,jpg,png,gif', 'max:2048'],
        ], [], ['avatar' => '头像图片']);

        $user = auth('ec')->user();
        $file = $request->file('avatar');
        $name = 'ec-' . $user->id . '-' . time() . '.' . strtolower($file->getClientOriginalExtension());
        $file->storeAs('ec-avatars', $name, 'public');

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        $user->forceFill(['avatar_path' => 'ec-avatars/' . $name])->save();

        return redirect()->route('ec.avatar')->with('status', '头像已更新');
    }
}
