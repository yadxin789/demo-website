<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(): View
    {
        $rows = $this->db()->table('ec_notifications')
            ->where('user_id', auth('ec')->id())->orderBy('id', 'desc')->paginate(10);
        return $this->resourceIndex('消息通知', [
            ['key' => 'title', 'label' => '标题'], ['key' => 'body', 'label' => '内容'],
            ['key' => 'read_at', 'label' => '已读时间'], ['key' => 'created_at', 'label' => '时间'],
        ], $rows, 'notification');
    }
}
