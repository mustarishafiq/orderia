<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jualan di kaunter: syif, laci duit dan cara bayar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('till_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            // 1 selagi syif terbuka, kosong selepas ditutup. Satu tempat hanya ada satu syif terbuka.
            $t->unsignedTinyInteger('live')->nullable()->default(1);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('closer_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('opening');
            // Diisi masa syif ditutup, supaya kiraan lama tak berubah.
            $t->integer('expected')->nullable();
            $t->unsignedInteger('counted')->nullable();
            $t->string('note', 300)->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['warehouse_id', 'live']);
            $t->index(['team_id', 'id']);
        });
        Schema::create('till_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('till_shift_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_return_id')->nullable()->constrained()->nullOnDelete();
            $t->string('token', 64)->nullable();
            // in, out atau refund. amount sentiasa positif.
            $t->string('kind', 10);
            $t->unsignedInteger('amount');
            $t->string('note', 200)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['till_shift_id', 'token']);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('till_shift_id')->nullable()->constrained()->nullOnDelete();
            $t->string('pay_by', 10)->nullable();
            $t->string('pay_ref', 60)->nullable();
            // Tunai yang pelanggan hulurkan, dalam sen.
            $t->unsignedInteger('tendered')->nullable();
            // Tunai dibundarkan kepada 5 sen terdekat. total kekal jumlah sebenar.
            $t->tinyInteger('rounding')->default(0);
            $t->index('till_shift_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['till_shift_id']);
            $t->dropConstrainedForeignId('till_shift_id');
            $t->dropColumn(['pay_by', 'pay_ref', 'tendered', 'rounding']);
        });
        Schema::dropIfExists('till_moves');
        Schema::dropIfExists('till_shifts');
    }
};
