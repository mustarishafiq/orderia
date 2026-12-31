<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Laporan chat membaca mesej ikut masa, dan mencari order ikut nombor telefon pembeli. */
    public function up(): void
    {
        Schema::table('chat_messages', fn (Blueprint $t) => $t->index(['team_id', 'sent_at']));
        Schema::table('orders', fn (Blueprint $t) => $t->index(['team_id', 'phone']));
    }

    public function down(): void
    {
        Schema::table('chat_messages', fn (Blueprint $t) => $t->dropIndex(['team_id', 'sent_at']));
        Schema::table('orders', fn (Blueprint $t) => $t->dropIndex(['team_id', 'phone']));
    }
};
