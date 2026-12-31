<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kedai dengan ratusan ribu order: laluan pantas untuk kiraan yang muncul di setiap halaman. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->timestamp('fee_asked_at')->nullable();
            $t->index('coupon_id');
            $t->index(['team_id', 'pay', 'paid_at', 'status', 'done_at', 'total'], 'orders_owed_index');
        });
        Schema::table('order_items', fn (Blueprint $t) => $t->index('promo_id'));
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $t) => $t->dropIndex(['promo_id']));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex('orders_owed_index');
            $t->dropIndex(['coupon_id']);
            $t->dropColumn('fee_asked_at');
        });
    }
};
