<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('key', 40)->unique();
            $t->string('name', 100)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('lang', 5);
            $t->timestamp('asked_at');
            $t->timestamp('told_at')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['team_id', 'product_id', 'phone']);
            $t->index(['team_id', 'asked_at']);
        });
        Schema::table('shopfronts', fn (Blueprint $t) => $t->boolean('waits')->default(true));
    }

    public function down(): void
    {
        Schema::dropIfExists('waits');
        Schema::table('shopfronts', fn (Blueprint $t) => $t->dropColumn('waits'));
    }
};
