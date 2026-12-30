<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Kod diskaun, promosi ikut tarikh dan harga borong ikut kuantiti. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20);
            // percent: per 10,000. rm: sen.
            $t->string('off_kind', 10);
            $t->unsignedInteger('off_value');
            $t->unsignedInteger('max_off')->nullable();
            $t->unsignedInteger('min_spend')->default(0);
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedInteger('per_buyer')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['team_id', 'code']);
        });
        Schema::create('promos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('off_kind', 10);
            $t->unsignedInteger('off_value');
            // Benar: semua produk. Kalau tidak, ikut promo_products.
            $t->boolean('everything')->default(false);
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['team_id', 'active']);
        });
        Schema::create('promo_products', function (Blueprint $t) {
            $t->foreignId('promo_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->primary(['promo_id', 'product_id']);
        });
        Schema::create('price_tiers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('min_qty');
            $t->unsignedInteger('price');
            $t->unique(['product_id', 'min_qty']);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            // Kod dan potongannya kekal pada order walaupun kod tu kemudian diubah atau dibuang.
            $t->string('coupon', 20)->nullable();
            // Sebahagian daripada discount, bukan tambahan.
            $t->unsignedInteger('coupon_off')->default(0);
        });
        Schema::table('order_items', function (Blueprint $t) {
            // Harga biasa masa order dibuat, kalau price lebih murah daripadanya.
            $t->unsignedInteger('was')->nullable();
            // tier atau promo.
            $t->string('why', 10)->nullable();
            $t->foreignId('promo_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $t) {
            $t->dropConstrainedForeignId('promo_id');
            $t->dropColumn(['was', 'why']);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('coupon_id');
            $t->dropColumn(['coupon', 'coupon_off']);
        });
        Schema::dropIfExists('price_tiers');
        Schema::dropIfExists('promo_products');
        Schema::dropIfExists('promos');
        Schema::dropIfExists('coupons');
    }
};
