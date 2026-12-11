@extends('ec::layouts.app')
@section('title', '更换头像')
@section('content')
<div class="ec-page-head"><h1>更换头像</h1></div>
<div class="card ec-card" style="max-width:560px">
    <div class="card-body">
        <div class="d-flex align-items-center gap-3 mb-4">
            @if ($user->avatar_path)
                <img class="ec-avatar ec-avatar-lg ec-avatar-img" src="{{ asset('storage/' . $user->avatar_path) }}" alt="当前头像">
            @else
                <span class="ec-avatar ec-avatar-lg">{{ mb_substr($user->name, 0, 1) }}</span>
            @endif
            <div class="small text-muted">
                当前头像将用于顶栏、聊天室与 AI 助手对话。<br>
                支持 JPG / PNG / GIF，单张不超过 2MB。
            </div>
        </div>

        <form method="POST" action="{{ route('ec.avatar.update') }}" enctype="multipart/form-data">
            @csrf
            <div class="mb-3">
                <label class="form-label">选择新头像</label>
                <input type="file" class="form-control @error('avatar') is-invalid @enderror" name="avatar" accept="image/*" required>
                @error('avatar')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <button class="btn btn-primary" type="submit">上传并保存</button>
        </form>
    </div>
</div>
@endsection
