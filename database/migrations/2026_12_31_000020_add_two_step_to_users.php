<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('two_secret')->nullable();
            $t->text('two_codes')->nullable();
            // Tempoh 30 saat kod terakhir yang diterima, supaya satu kod tak boleh diguna dua kali.
            $t->unsignedBigInteger('two_step')->nullable();
            $t->timestamp('two_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['two_secret', 'two_codes', 'two_step', 'two_at']));
    }
};
