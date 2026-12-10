<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_home_shows_six_demo_systems(): void
    {
        $response = $this->get(route('portal.home'));

        $response->assertOk()
            ->assertSee('六套企业管理系统')
            ->assertSee('一个入口，全部点得动')
            ->assertSee('制造 ERP、研发项目管理、线下网点SHOP管理系统、车间 MES、人事 HR、多平台电商统一管理系统。')
            ->assertSee('先看六套系统');

        $this->assertCount(6, $response->viewData('products'));
    }

    public function test_cards_point_to_public_preview_pages(): void
    {
        $response = $this->get(route('portal.home'));
        $response->assertOk();

        foreach (config('products.products', []) as $code => $product) {
            if (! ($product['enabled'] ?? false)) {
                continue;
            }

            $response->assertSee(route($code . '.preview'));
            $this->get(route($code . '.preview'))
                ->assertOk()
                ->assertSee($product['label']);
        }
    }
}
