<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Telefon atau komputer yang menerima notis. Satu browser hanya milik orang yang terakhir menghidupkannya.
        Schema::create('push_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('hash', 64)->unique();
            $t->text('endpoint');
            $t->string('p256dh', 100);
            $t->text('auth');
            $t->string('name', 60);
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->timestamps();
        });
        // Apa yang dah dihantar kepada orang ni, supaya perkara sama tak dihantar dua kali.
        Schema::table('users', fn (Blueprint $t) => $t->json('told')->nullable());
        // Kunci pelayan untuk push, dibuat sendiri kali pertama ia diperlukan.
        Schema::table('platform', fn (Blueprint $t) => $t->text('push_keys')->nullable());
    }

    public function down(): void
    {
        Schema::dropIfExists('push_devices');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('told'));
        Schema::table('platform', fn (Blueprint $t) => $t->dropColumn('push_keys'));
    }
};
