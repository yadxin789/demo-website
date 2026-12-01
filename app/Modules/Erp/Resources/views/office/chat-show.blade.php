@extends('erp::layouts.admin')

@section('title', '聊天室')

@section('content')
    <div class="d-flex align-items-center mb-3">
        <a href="{{ route('erp.office.chat.rooms') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i>返回列表
        </a>
    </div>

@include('erp::office.partials.chat-shell')
@endsection
