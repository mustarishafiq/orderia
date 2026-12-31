<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('baskets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('key', 40)->unique();
            // Borang yang mengisinya, supaya pembeli yang membetulkan nombor tak jadi dua baris.
            $t->string('form', 64)->nullable();
            $t->string('name', 100)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('lang', 5);
            $t->json('items');
            $t->unsignedBigInteger('total');
            $t->timestamp('seen_at');
            $t->timestamp('reminded_at')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['team_id', 'phone']);
            $t->index(['team_id', 'form']);
            $t->index(['team_id', 'seen_at']);
        });
        Schema::table('shopfronts', fn (Blueprint $t) => $t->boolean('baskets')->default(true));
    }

    public function down(): void
    {
        Schema::dropIfExists('baskets');
        Schema::table('shopfronts', fn (Blueprint $t) => $t->dropColumn('baskets'));
    }
};
