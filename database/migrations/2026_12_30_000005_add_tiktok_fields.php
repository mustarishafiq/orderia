<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kunci kedai yang TikTok Shop minta dalam setiap permintaan.
        Schema::table('market_shops', fn (Blueprint $t) => $t->text('cipher')->nullable());
        // Gudang stok di TikTok Shop. Teks kosong bermaksud lebih dari satu gudang.
        Schema::table('listings', fn (Blueprint $t) => $t->string('warehouse', 32)->nullable());
    }

    public function down(): void
    {
        Schema::table('listings', fn (Blueprint $t) => $t->dropColumn('warehouse'));
        Schema::table('market_shops', fn (Blueprint $t) => $t->dropColumn('cipher'));
    }
};
