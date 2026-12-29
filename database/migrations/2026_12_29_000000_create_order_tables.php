<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Semua duit disimpan dalam sen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('variant', 60)->nullable();
            $t->string('sku', 60);
            $t->unsignedInteger('price');
            $t->unsignedInteger('cost')->default(0);
            $t->string('photo')->nullable();
            $t->unsignedInteger('on_hand')->default(0);
            $t->unsignedInteger('reserved')->default(0);
            $t->unsignedInteger('low_at')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['team_id', 'sku']);
            $t->index(['team_id', 'active', 'name']);
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('phone', 20);
            $t->string('address', 300)->nullable();
            $t->string('postcode', 10)->nullable();
            $t->string('city', 60)->nullable();
            $t->string('state', 40)->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'phone']);
            $t->index(['team_id', 'name']);
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('channel', 20);
            // Kod sekali guna daripada borang, supaya tekan Simpan dua kali tak jadi dua order.
            $t->string('token', 64)->nullable();
            $t->string('status', 12)->default('new');
            // Sebab order baru belum boleh diproses: address, stock atau unpaid.
            $t->string('hold', 12)->nullable();
            $t->boolean('stock_held')->default(false);
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 100);
            $t->string('phone', 20);
            $t->string('address', 300)->nullable();
            $t->string('postcode', 10)->nullable();
            $t->string('city', 60)->nullable();
            $t->string('state', 40)->nullable();
            $t->string('courier', 20);
            $t->string('tracking', 60)->nullable();
            $t->string('pay', 10);
            $t->timestamp('paid_at')->nullable();
            $t->unsignedInteger('subtotal');
            $t->unsignedInteger('shipping')->default(0);
            $t->unsignedInteger('discount')->default(0);
            $t->unsignedInteger('total');
            $t->string('note', 500)->nullable();
            $t->timestamp('printed_at')->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamp('packed_at')->nullable();
            $t->timestamp('shipped_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'number']);
            $t->unique(['team_id', 'token']);
            $t->index(['team_id', 'status', 'hold', 'id']);
            $t->index(['team_id', 'created_at']);
            $t->index(['team_id', 'customer_id']);
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            // Salinan masa order dibuat. Tukar harga produk tak ubah order lama.
            $t->string('name', 120);
            $t->string('variant', 60)->nullable();
            $t->string('sku', 60);
            $t->unsignedInteger('price');
            $t->unsignedInteger('cost')->default(0);
            $t->unsignedInteger('qty');
        });

        Schema::create('order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20);
            $t->string('note', 300)->nullable();
            $t->timestamp('created_at');
        });

        Schema::create('stock_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 12);
            $t->integer('qty');
            $t->unsignedInteger('balance');
            $t->string('note', 200)->nullable();
            $t->timestamp('created_at');
            $t->index(['team_id', 'product_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['stock_moves', 'order_events', 'order_items', 'orders', 'customers', 'products'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
