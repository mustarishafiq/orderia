<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('einvoice_links', function (Blueprint $t) {
            // Kod dalam pautan awam kedai. Kekal, supaya QR yang dah dicetak terus berfungsi.
            $t->string('code', 12)->nullable()->unique();
            $t->boolean('ask')->default(false);
            $t->boolean('ask_auto')->default(false);
        });
        // Satu permintaan setiap order. Kalau pembeli minta semula, baris yang sama digunakan.
        Schema::create('einvoice_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('mode', 10);
            // open (tunggu kedai semak), ready (tunggu duit masuk), sent atau declined.
            $t->string('status', 10)->default('open');
            // Butiran cukai pembeli, disulitkan.
            $t->text('data');
            $t->foreignId('einvoice_id')->nullable()->constrained()->nullOnDelete();
            $t->string('reason', 300)->nullable();
            $t->timestamp('asked_at');
            $t->timestamps();
            $t->index(['team_id', 'mode', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('einvoice_requests');
        Schema::table('einvoice_links', function (Blueprint $t) {
            $t->dropUnique(['code']);
            $t->dropColumn(['code', 'ask', 'ask_auto']);
        });
    }
};
