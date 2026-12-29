<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kadar ada dua jenis. percent: 1000 bermaksud 10%. unit: sen bagi setiap unit. Kosong bermaksud ikut kadar di atasnya.
        $rate = function (Blueprint $t) {
            $t->string('com_kind', 8)->nullable();
            $t->unsignedInteger('com_value')->nullable();
        };
        Schema::create('sellers', function (Blueprint $t) use ($rate) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            // Ejen luar tiada akaun staf.
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 80);
            $t->string('phone', 20)->nullable();
            $rate($t);
            $t->string('bank', 60)->nullable();
            $t->text('account')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['team_id', 'user_id']);
        });
        Schema::table('products', $rate);
        // Kadar masa order dibuat, supaya kadar baru tak mengubah order lama.
        Schema::table('order_items', $rate);
        Schema::create('commission_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('seller_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('token', 64)->nullable();
            $t->unsignedInteger('orders');
            // Dalam sen. extra ialah bonus, atau potongan kalau negatif.
            $t->bigInteger('amount');
            $t->bigInteger('extra')->default(0);
            $t->string('extra_note', 100)->nullable();
            $t->date('paid_on');
            $t->string('ref', 100)->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'token']);
            $t->index(['team_id', 'paid_on']);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('seller_id')->nullable()->constrained()->nullOnDelete();
            // commission dah tolak barang yang dipulangkan. commission_paid ialah jumlah yang dah dibayar kepada penjual.
            $t->integer('commission')->default(0);
            $t->integer('commission_paid')->default(0);
            $t->index(['team_id', 'seller_id', 'created_at']);
        });
        Schema::create('commission_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('commission_payout_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->integer('amount');
            $t->unique(['commission_payout_id', 'order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_lines');
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['team_id', 'seller_id', 'created_at']);
            $t->dropConstrainedForeignId('seller_id');
            $t->dropColumn(['commission', 'commission_paid']);
        });
        Schema::dropIfExists('commission_payouts');
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn(['com_kind', 'com_value']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['com_kind', 'com_value']));
        Schema::dropIfExists('sellers');
    }
};
