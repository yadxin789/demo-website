<?php

namespace App\Modules\Shop\Http\Controllers\System;

use App\Modules\Shop\Http\Controllers\Controller;
use App\Modules\Shop\Http\Requests\System\PostRequest;
use App\Modules\Shop\Models\Post;
use App\Modules\Shop\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * 岗位字典管理：岗位是组织编制，区别于作为权限集合的角色。
 */
class PostManageController extends Controller
{
    public function index(): View
    {
        $posts = Post::with('role')->orderBy('sort_order')->orderBy('id')->get();

        return view('shop::system.posts.index', compact('posts'));
    }

    public function create(): View
    {
        return view('shop::system.posts.create', [
            'roles' => Role::orderBy('id')->get(),
        ]);
    }

    public function store(PostRequest $request): RedirectResponse
    {
        Post::create($request->validated());

        return redirect()->route('shop.admin.posts.index')->with('status', '岗位已创建');
    }

    public function edit(Post $post): View
    {
        return view('shop::system.posts.edit', [
            'post' => $post,
            'roles' => Role::orderBy('id')->get(),
        ]);
    }

    public function update(PostRequest $request, Post $post): RedirectResponse
    {
        $post->update($request->validated());

        return redirect()->route('shop.admin.posts.index')->with('status', '岗位已更新');
    }

    public function destroy(Post $post): RedirectResponse
    {
        if ($post->users()->exists()) {
            return redirect()->route('shop.admin.posts.index')->with('error', '该岗位已分配给账号，不能删除');
        }

        $post->delete();

        return redirect()->route('shop.admin.posts.index')->with('status', '岗位已删除');
    }
}
