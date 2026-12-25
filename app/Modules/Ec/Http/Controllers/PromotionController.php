<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Models\Coupon;
use App\Modules\Ec\Models\PriceRule;
use App\Modules\Ec\Models\Promotion;
use App\Modules\Ec\Services\PromotionCalculator;
use App\Modules\Ec\Services\PromotionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PromotionController extends Controller
{
    public function index(): View
    {
        $promotions = Promotion::orderBy('priority', 'desc')->orderBy('id')->paginate(10);
        $coupons = Coupon::orderBy('id', 'desc')->paginate(10);
        $rules = PriceRule::orderBy('priority', 'desc')->orderBy('id')->get();

        return view('ec::promotion.index', compact('promotions', 'coupons', 'rules'));
    }

    public function promotionStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if ($this->db()->table('promotions')->where('code', $value)->exists()) {
                    $fail('活动编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', 'string', 'in:full_reduction,discount,free_shipping,gift'],
            'scope' => ['nullable', 'string', 'max:120'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date'],
            'priority' => ['nullable', 'integer', 'min:0'],
            'mutex_group' => ['nullable', 'string', 'max:40'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'threshold' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'string', 'in:active,disabled'],
            'remark' => ['nullable', 'string'],
        ]);
        app(PromotionService::class)->createPromotion($data);

        return redirect()->route('ec.promotion.index')->with('status', '促销活动已保存');
    }

    public function promotionToggle(int $id): RedirectResponse
    {
        $row = $this->db()->table('promotions')->where('id', $id)->firstOrFail();
        app(PromotionService::class)->togglePromotion($row);

        return redirect()->route('ec.promotion.index')->with('status', '活动状态已更新');
    }

    public function couponStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if ($this->db()->table('coupons')->where('code', $value)->exists()) {
                    $fail('券编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', 'string', 'in:amount,discount'],
            'value' => ['required', 'numeric', 'min:0'],
            'threshold' => ['nullable', 'numeric', 'min:0'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date'],
            'total_qty' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', 'string', 'in:active,disabled'],
            'remark' => ['nullable', 'string'],
        ]);
        app(PromotionService::class)->createCoupon($data);

        return redirect()->route('ec.promotion.index')->with('status', '优惠券已保存');
    }

    public function couponToggle(int $id): RedirectResponse
    {
        $row = $this->db()->table('coupons')->where('id', $id)->firstOrFail();
        app(PromotionService::class)->toggleCoupon($row);

        return redirect()->route('ec.promotion.index')->with('status', '券状态已更新');
    }

    /**
     * 对指定订单执行优惠试算并落库明细，回写订单优惠与应付金额。
     */
    public function trial(int $orderId): RedirectResponse
    {
        $result = app(PromotionCalculator::class)->apply($orderId);
        app(PromotionService::class)->recordTrial($orderId, $result);

        return redirect()->route('ec.order.show', $orderId)
            ->with('status', "优惠试算完成：优惠 ¥{$result['discount']}，应付 ¥{$result['paid_amount']}");
    }

    public function ruleStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if ($this->db()->table('price_rules')->where('code', $value)->exists()) {
                    $fail('规则编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:160'],
            'target' => ['required', 'string', 'in:category,brand,amount'],
            'condition' => ['nullable', 'string', 'max:255'],
            'action' => ['nullable', 'string', 'max:255'],
            'priority' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', 'string', 'in:active,disabled'],
        ]);
        app(PromotionService::class)->createPriceRule($data);

        return redirect()->route('ec.promotion.index')->with('status', '定价规则已保存');
    }
}
