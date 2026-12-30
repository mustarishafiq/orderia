<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Webhook yang dibuat oleh sistem luar sendiri. Ia mati bersama kuncinya.
        Schema::table('hooks', fn (Blueprint $t) => $t->unsignedBigInteger('api_key_id')->nullable()->unique());
    }

    public function down(): void
    {
        Schema::table('hooks', fn (Blueprint $t) => $t->dropUnique(['api_key_id']));
        Schema::table('hooks', fn (Blueprint $t) => $t->dropColumn('api_key_id'));
    }
};
