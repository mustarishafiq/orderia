<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('stars');
            $t->string('text', 600)->nullable();
            $t->string('photo')->nullable();
            $t->string('name', 40)->nullable();
            // Kosong bermaksud kedai belum semak.
            $t->boolean('shown')->nullable();
            $t->string('reply', 400)->nullable();
            $t->timestamp('sent_at');
            $t->timestamps();
            $t->unique(['order_id', 'product_id']);
            $t->index(['team_id', 'shown', 'sent_at']);
            $t->index(['product_id', 'shown']);
        });
        Schema::table('shopfronts', fn (Blueprint $t) => $t->boolean('reviews')->default(true));
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::table('shopfronts', fn (Blueprint $t) => $t->dropColumn('reviews'));
    }
};
