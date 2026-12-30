<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Notis yang dah dilihat dan kumpulan yang ditutup, untuk setiap orang.
        Schema::table('users', fn (Blueprint $t) => $t->json('bell')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('bell'));
    }
};
