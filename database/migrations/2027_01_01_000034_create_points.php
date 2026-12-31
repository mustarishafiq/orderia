<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            // Baki semasa. Boleh jadi negatif kalau barang dipulangkan selepas matanya dibelanjakan.
            $t->integer('points')->default(0);
            $t->index(['team_id', 'points']);
        });
        Schema::table('coupons', function (Blueprint $t) {
            // Kod yang ditukar daripada mata hanya untuk pelanggan ni.
            $t->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
        });
        Schema::create('point_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // earn, take, spend, back, adjust, expire
            $t->string('kind', 10);
            $t->integer('points');
            // Kadar masa mata diberi, supaya pulangan barang guna kadar yang sama.
            $t->unsignedInteger('rate')->nullable();
            $t->string('note', 120)->nullable();
            $t->timestamp('created_at');
            $t->index(['customer_id', 'id']);
            $t->index(['team_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_moves');
        Schema::table('coupons', fn (Blueprint $t) => $t->dropConstrainedForeignId('customer_id'));
        Schema::table('customers', function (Blueprint $t) {
            $t->dropIndex(['team_id', 'points']);
            $t->dropColumn('points');
        });
    }
};
