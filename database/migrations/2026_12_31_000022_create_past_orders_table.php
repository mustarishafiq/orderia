<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Order daripada sistem lama. Berasingan daripada orders, supaya stok, duit COD, komisen, e-Invois dan had pelan tak terusik.
        Schema::create('past_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('import_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('token', 40);
            $t->string('ref', 60)->nullable();
            $t->dateTime('placed_at');
            $t->string('status', 10);
            $t->string('channel', 40)->nullable();
            $t->string('name', 100)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('address', 400)->nullable();
            $t->string('tracking', 60)->nullable();
            $t->string('note', 400)->nullable();
            $t->json('items');
            $t->unsignedInteger('total');
            $t->timestamps();
            $t->unique(['team_id', 'token']);
            $t->index(['team_id', 'placed_at']);
            $t->index(['team_id', 'ref']);
            $t->index(['customer_id', 'placed_at']);
        });

        Schema::table('customers', function (Blueprint $t) {
            $t->foreignId('import_id')->nullable()->constrained()->nullOnDelete();
            // Jumlah daripada past_orders, supaya senarai pelanggan boleh disusun tanpa mengira semula.
            $t->unsignedInteger('past_n')->default(0);
            $t->unsignedBigInteger('past_rm')->default(0);
            $t->dateTime('past_at')->nullable();
        });

        Schema::table('imports', fn (Blueprint $t) => $t->timestamp('undone_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('imports', fn (Blueprint $t) => $t->dropColumn('undone_at'));
        Schema::table('customers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('import_id');
            $t->dropColumn(['past_n', 'past_rm', 'past_at']);
        });
        Schema::dropIfExists('past_orders');
    }
};
