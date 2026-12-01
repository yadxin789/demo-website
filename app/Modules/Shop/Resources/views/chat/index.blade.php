@extends('shop::layouts.app')
@use(App\Modules\Shop\Models\ChatRoom)

@section('title', '站内聊天')
@section('heading', '站内聊天')

@section('content')
    @if (session('status'))
        <div class="alert alert-success" role="status">{{ session('status') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <div class="card mb-3">
                <div class="card-header"><i class="fa-solid fa-users me-1"></i>发起群聊</div>
                <div class="card-body">
                    <form method="post" action="{{ route('shop.chat.groups.store') }}">
                        @csrf
                        <div class="mb-3">
                            <label for="name" class="form-label">群名称 <span aria-hidden="true">*</span></label>
                            <input type="text" id="name" name="name" class="form-control" required maxlength="50">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">选择成员</label>
                            <div class="d-flex flex-column gap-2" style="max-block-size:12rem;overflow:auto;">
                                @forelse ($users as $user)
                                    <div class="form-check">
                                        <input type="checkbox" id="member-{{ $user->id }}" name="member_ids[]"
                                               value="{{ $user->id }}" class="form-check-input">
                                        <label class="form-check-label" for="member-{{ $user->id }}">{{ $user->name }}（{{ $user->username }}）</label>
                                    </div>
                                @empty
                                    <span class="text-muted small">暂无可邀请的成员</span>
                                @endforelse
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus me-1"></i>创建群聊</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="fa-solid fa-user-plus me-1"></i>发起私聊</div>
                <div class="card-body">
                    <div class="d-flex flex-column gap-2">
                        @forelse ($users as $user)
                            <form method="post" action="{{ route('shop.chat.direct.store') }}" class="d-flex justify-content-between align-items-center">
                                @csrf
                                <span>{{ $user->name }}<span class="text-muted small ms-2">{{ $user->username }}</span></span>
                                <button type="submit" class="btn btn-outline-secondary btn-sm">发消息</button>
                                <input type="hidden" name="target_user_id" value="{{ $user->id }}">
                            </form>
                        @empty
                            <span class="text-muted small">暂无可私聊的成员</span>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="card p-0">
                <div class="card-header"><i class="fa-solid fa-comments me-1"></i>我的会话</div>
                <div class="table-wrapper">
                    <table class="table table-hover mb-0">
                        <caption class="visually-hidden">会话列表</caption>
                        <thead>
                            <tr>
                                <th scope="col">会话</th>
                                <th scope="col">最近消息</th>
                                <th scope="col" class="text-end">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rooms as $room)
                                @php($last = $room->messages()->first())
                                <tr>
                                    <td>
                                        @if ($room->type === ChatRoom::TYPE_GROUP)
                                            <span class="badge text-bg-primary">{{ $room->name }}</span>
                                        @else
                                            <span class="badge text-bg-secondary">私聊</span>
                                        @endif
                                    </td>
                                    <td class="small text-muted">
                                        {{ $last ? \Illuminate\Support\Str::limit($last->body, 40) : '暂无消息' }}
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('shop.chat.show', $room) }}" class="btn btn-sm btn-outline-secondary">进入</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4">还没有会话，从左侧选择成员或创建群聊</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
