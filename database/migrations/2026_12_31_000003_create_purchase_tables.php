<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('contact', 100)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('address', 300)->nullable();
            $t->string('note', 500)->nullable();
            // Berapa hari biasanya dari pesan sampai barang tiba.
            $t->unsignedSmallInteger('lead_days')->default(7);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['team_id', 'name']);
        });

        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('number');
            $t->string('token', 64)->nullable();
            // draft, ordered, partial (sebahagian dah sampai), done, cancelled.
            $t->string('status', 10)->default('draft');
            $t->unsignedBigInteger('subtotal')->default(0);
            $t->unsignedInteger('shipping')->default(0);
            $t->unsignedBigInteger('total')->default(0);
            $t->boolean('recost')->default(true);
            $t->date('expect_on')->nullable();
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('paid')->nullable();
            $t->string('paid_ref', 100)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('ordered_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'number']);
            $t->unique(['team_id', 'token']);
            $t->index(['team_id', 'status', 'expect_on']);
        });

        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('qty');
            $t->unsignedInteger('cost');
            // Dah masuk rak. Yang rosak tak dikira sampai, supplier masih berhutang.
            $t->unsignedInteger('got')->default(0);
            $t->unsignedInteger('damaged')->default(0);
            $t->unique(['purchase_id', 'product_id']);
        });

        Schema::create('purchase_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('token', 64);
            $t->unsignedInteger('good');
            $t->unsignedInteger('damaged')->default(0);
            $t->string('note', 200)->nullable();
            $t->timestamp('created_at');
            $t->unique(['purchase_id', 'token']);
        });

        Schema::table('teams', fn (Blueprint $t) => $t->unsignedInteger('next_purchase')->default(1001));
        Schema::table('products', fn (Blueprint $t) => $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('stock_moves', fn (Blueprint $t) => $t->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('stock_moves', fn (Blueprint $t) => $t->dropConstrainedForeignId('purchase_id'));
        Schema::table('products', fn (Blueprint $t) => $t->dropConstrainedForeignId('supplier_id'));
        Schema::table('teams', fn (Blueprint $t) => $t->dropColumn('next_purchase'));
        Schema::dropIfExists('purchase_receipts');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('suppliers');
    }
};
