<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cod_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('token', 64)->nullable();
            $t->string('courier', 20);
            $t->unsignedInteger('orders');
            // Dalam sen. Beza antara dua nombor ni ialah caj yang courier tolak.
            $t->unsignedBigInteger('expected');
            $t->unsignedBigInteger('received');
            $t->date('received_on');
            $t->string('ref', 100)->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'token']);
            $t->index(['team_id', 'received_on']);
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('cod_payout_id')->nullable()->constrained()->nullOnDelete();
            $t->index(['team_id', 'pay', 'status', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['team_id', 'pay', 'status', 'paid_at']);
            $t->dropConstrainedForeignId('cod_payout_id');
        });
        Schema::dropIfExists('cod_payouts');
    }
};
