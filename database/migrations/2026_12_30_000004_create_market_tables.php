<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_shops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('market', 12);
            $t->string('ext', 32);
            // Hanya satu syarikat boleh pegang kedai yang sama pada satu masa. Kosong selepas diputuskan.
            $t->string('claim', 48)->nullable()->unique();
            $t->string('name', 120);
            $t->text('access_token')->nullable();
            $t->text('refresh_token')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('broken_at')->nullable();
            $t->boolean('demo')->default(false);
            $t->boolean('push_stock')->default(false);
            $t->timestamp('since')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamp('listed_at')->nullable();
            $t->string('error', 300)->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'market', 'ext']);
        });

        Schema::create('listings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('market_shop_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('item_id');
            // 0 bermaksud iklan tanpa variasi.
            $t->unsignedBigInteger('model_id')->default(0);
            $t->string('name', 255);
            $t->string('variant', 150)->nullable();
            $t->string('sku', 100)->nullable();
            $t->string('photo', 500)->nullable();
            $t->unsignedInteger('price')->default(0);
            // Stok terakhir yang diketahui di marketplace.
            $t->unsignedInteger('stock')->default(0);
            $t->unsignedInteger('grams')->default(0);
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('live')->default(true);
            $t->string('error', 300)->nullable();
            $t->timestamps();
            $t->unique(['market_shop_id', 'item_id', 'model_id']);
            $t->index(['team_id', 'live', 'product_id']);
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('market_shop_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ext', 40)->nullable();
            $t->string('ext_status', 24)->nullable();
            $t->string('ext_package', 40)->nullable();
            $t->timestamp('ship_by')->nullable();
            $t->timestamp('arranged_at')->nullable();
            // Jumlah order tolak duit yang marketplace sebenarnya bayar.
            $t->integer('market_fee')->nullable();
            $t->unique(['market_shop_id', 'ext']);
        });

        Schema::table('order_items', function (Blueprint $t) {
            // Kosong selagi iklan marketplace belum dipadankan dengan produk.
            $t->foreignId('product_id')->nullable()->change();
            $t->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $t) => $t->dropConstrainedForeignId('listing_id'));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropUnique(['market_shop_id', 'ext']);
            $t->dropConstrainedForeignId('market_shop_id');
            $t->dropColumn(['ext', 'ext_status', 'ext_package', 'ship_by', 'arranged_at', 'market_fee']);
        });
        Schema::dropIfExists('listings');
        Schema::dropIfExists('market_shops');
    }
};
