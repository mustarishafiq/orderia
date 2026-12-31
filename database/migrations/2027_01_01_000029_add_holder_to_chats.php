<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Siapa yang urus setiap chat. */
    public function up(): void
    {
        Schema::table('chats', function (Blueprint $t) {
            // Tiada kunci asing: SQLite perlu bina semula jadual untuknya. User melepaskan chatnya sendiri.
            $t->unsignedBigInteger('user_id')->nullable();
            // Diberi oleh orang lain dan belum dibuka oleh pemegangnya.
            $t->timestamp('given_at')->nullable();
            $t->index(['team_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('chats', function (Blueprint $t) {
            $t->dropIndex(['team_id', 'user_id']);
            $t->dropColumn(['user_id', 'given_at']);
        });
    }
};
