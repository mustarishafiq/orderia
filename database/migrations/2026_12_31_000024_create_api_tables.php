<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 60);
            $t->string('tail', 4);
            $t->string('hash', 64)->unique();
            $t->boolean('write')->default(false);
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('hooks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('url', 500);
            $t->json('events');
            $t->text('secret');
            $t->boolean('active')->default(true);
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('failing_at')->nullable();
            $t->timestamp('broken_at')->nullable();
            $t->timestamps();
        });
        Schema::create('hook_sends', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('hook_id')->constrained()->cascadeOnDelete();
            $t->uuid('uid');
            $t->string('event', 30);
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('body')->nullable();
            $t->string('status', 10)->default('queued');
            $t->unsignedSmallInteger('code')->nullable();
            $t->string('error', 300)->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('next_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'next_at']);
            $t->index(['hook_id', 'status', 'next_at']);
            $t->index(['team_id', 'status', 'id']);
            $t->index('created_at');
        });
        // Kunci yang dah dipadam tak mengubah order lama, jadi tiada kekangan di sini.
        Schema::table('orders', fn (Blueprint $t) => $t->unsignedBigInteger('api_key_id')->nullable());
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('api_key_id'));
        Schema::dropIfExists('hook_sends');
        Schema::dropIfExists('hooks');
        Schema::dropIfExists('api_keys');
    }
};
