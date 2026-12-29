<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nombor WhatsApp kedai sendiri, supaya pembeli nampak nama kedai.
        Schema::create('whatsapp_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('phone_id', 40);
            $t->string('account_id', 40);
            $t->text('token');
            $t->text('secret');
            $t->string('number', 40)->nullable();
            $t->string('name', 120)->nullable();
            // Sebahagian alamat webhook. Setiap kedai ada alamat sendiri sebab kunci Metanya pun sendiri.
            $t->string('hook', 40)->unique();
            $t->string('verify', 40);
            $t->timestamp('hook_at')->nullable();
            // "shipped.ms" => status kelulusan Meta.
            $t->json('templates')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->boolean('demo')->default(false);
            $t->timestamp('broken_at')->nullable();
            $t->timestamps();
        });

        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            // Kosong untuk mesej contoh.
            $t->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('channel', 5);
            $t->string('kind', 12);
            $t->string('to', 190);
            $t->json('data');
            $t->string('status', 10)->default('queued');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('next_at')->nullable();
            $t->string('external_id', 190)->nullable()->index();
            $t->string('error', 300)->nullable();
            $t->boolean('demo')->default(false);
            $t->timestamps();
            // Satu berita sekali sahaja, walaupun status order ditekan dua kali.
            $t->unique(['order_id', 'kind', 'channel']);
            $t->index(['status', 'next_at']);
            $t->index(['team_id', 'status', 'id']);
        });

        Schema::table('customers', function (Blueprint $t) {
            $t->string('email', 190)->nullable();
            $t->timestamp('wa_stopped_at')->nullable();
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->string('email', 190)->nullable();
            $t->boolean('notify')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['email', 'notify']));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['email', 'wa_stopped_at']));
        Schema::dropIfExists('messages');
        Schema::dropIfExists('whatsapp_links');
    }
};
