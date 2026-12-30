<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Siapa ubah apa. Order dan stok ada rekod sendiri (order_events, stock_moves) dan dibaca terus dari situ.
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('area', 12);
            $t->string('type', 20);
            $t->string('kind', 20);
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('name', 190)->nullable();
            $t->json('changes')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index(['team_id', 'created_at']);
            $t->index(['team_id', 'type', 'subject_id']);
        });
        Schema::table('order_events', fn (Blueprint $t) => $t->index(['user_id', 'created_at']));
        Schema::table('stock_moves', fn (Blueprint $t) => $t->index(['team_id', 'created_at']));
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
        Schema::table('order_events', fn (Blueprint $t) => $t->dropIndex(['user_id', 'created_at']));
        Schema::table('stock_moves', fn (Blueprint $t) => $t->dropIndex(['team_id', 'created_at']));
    }
};
