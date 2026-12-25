<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T-CP4：订单优惠试算明细。每行记录命中的活动/券/规则及其优惠金额与口径，
 * 订单主表 discount 为明细合计，paid_amount = 明细合计后应付。
 */
return new class extends Migration
{
    protected $connection = 'ec';

    public function up(): void
    {
        Schema::connection('ec')->create('order_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('platform_orders')->cascadeOnDelete();
            $table->string('source_type', 24)->index();
            $table->foreignId('source_id')->nullable();
            $table->string('source_name', 160);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->json('detail')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('ec')->dropIfExists('order_discounts');
    }
};
