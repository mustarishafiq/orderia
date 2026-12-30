<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Berita e-Invois boleh berulang untuk order yang sama, contohnya ditolak dua kali. ref membezakannya.
        Schema::table('messages', fn (Blueprint $t) => $t->string('ref', 24)->default(''));
        // Yang baru dibuat dulu, sebab MySQL perlukan indeks order_id sentiasa ada untuk kunci asingnya.
        Schema::table('messages', fn (Blueprint $t) => $t->unique(['order_id', 'kind', 'channel', 'ref']));
        Schema::table('messages', fn (Blueprint $t) => $t->dropUnique(['order_id', 'kind', 'channel']));
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $t) => $t->unique(['order_id', 'kind', 'channel']));
        Schema::table('messages', fn (Blueprint $t) => $t->dropUnique(['order_id', 'kind', 'channel', 'ref']));
        Schema::table('messages', fn (Blueprint $t) => $t->dropColumn('ref'));
    }
};
