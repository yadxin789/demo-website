<?php

declare(strict_types=1);

namespace App\Modules\Ec\Http\Controllers;

use App\Modules\Ec\Models\Currency;
use App\Modules\Ec\Models\ExchangeRate;
use App\Modules\Ec\Services\CurrencyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CurrencyController extends Controller
{
    public function index(): View
    {
        $currencies = Currency::orderBy('id')->get();
        $rates = ExchangeRate::orderByDesc('rate_date')->orderBy('id')->paginate(10);

        return view('ec::currency.index', compact('currencies', 'rates'));
    }

    public function storeCurrency(Request $request): RedirectResponse
    {
        $data = $this->validatedCurrency($request, null);
        app(CurrencyService::class)->createCurrency($data);

        return redirect()->route('ec.currency.index')->with('status', '币种已添加');
    }

    public function updateCurrency(Request $request, int $id): RedirectResponse
    {
        $currency = $this->db()->table('currencies')->where('id', $id)->firstOrFail();
        $data = $this->validatedCurrency($request, $id);
        app(CurrencyService::class)->updateCurrency($currency, $data);

        return redirect()->route('ec.currency.index')->with('status', '币种已更新');
    }

    public function storeRate(Request $request): RedirectResponse
    {
        $data = $this->validatedRate($request, null);
        app(CurrencyService::class)->createRate($data);

        return redirect()->route('ec.currency.index')->with('status', '汇率已录入（演示录入，不接实时汇率源）');
    }

    public function updateRate(Request $request, int $id): RedirectResponse
    {
        $rate = $this->db()->table('exchange_rates')->where('id', $id)->firstOrFail();
        $data = $this->validatedRate($request, $id);
        app(CurrencyService::class)->updateRate($rate, $data);

        return redirect()->route('ec.currency.index')->with('status', '汇率已更新');
    }

    private function validatedCurrency(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:8', function ($attribute, $value, $fail) use ($ignoreId) {
                $exists = $this->db()->table('currencies')->where('code', $value)
                    ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
                if ($exists) {
                    $fail('币种编码已存在');
                }
            }],
            'name' => ['required', 'string', 'max:60'],
            'symbol' => ['nullable', 'string', 'max:8'],
            'decimal_places' => ['nullable', 'integer', 'min:0', 'max:4'],
            'is_base' => ['nullable', 'boolean'],
            'status' => ['required', 'string', 'in:active,disabled'],
        ]);
    }

    private function validatedRate(Request $request, ?int $ignoreId): array
    {
        return $request->validate([
            'base_code' => ['required', 'string', 'max:8'],
            'target_code' => ['required', 'string', 'max:8'],
            'rate' => ['required', 'numeric', 'min:0.000001'],
            'rate_date' => ['required', 'date'],
            'status' => ['required', 'string', 'in:active,disabled'],
        ]);
    }
}
