<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lazada tak benarkan log masuk dipanjangkan. Selepas tarikh ni penjual mesti sambung semula.
        Schema::table('market_shops', fn (Blueprint $t) => $t->timestamp('relogin_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('market_shops', fn (Blueprint $t) => $t->dropColumn('relogin_at'));
    }
};
