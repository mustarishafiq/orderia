<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** SQLite bina semula jadual bila lajur diubah. Dalam transaksi, kunci asing kekal hidup dan mesejnya ikut terpadam. */
    public $withinTransaction = false;

    /** Balasan WhatsApp duduk dalam inbox yang sama dengan chat marketplace. */
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::table('chats', function (Blueprint $t) {
            $t->unsignedBigInteger('market_shop_id')->nullable()->change();
            // Untuk WhatsApp, ini id pembeli daripada Meta. Ia kekal ada walaupun nombornya disorok.
            $t->string('ext', 160)->nullable()->change();
        });
        Schema::table('chats', function (Blueprint $t) {
            // Id nombor WhatsApp kedai. Kosong untuk chat marketplace.
            $t->string('wa', 40)->nullable();
            $t->string('phone', 20)->nullable();
            // Mesej terakhir pembeli. WhatsApp hanya boleh dibalas dalam 24 jam selepasnya.
            $t->timestamp('asked_at')->nullable();
            $t->unique(['team_id', 'wa', 'ext']);
            $t->unique(['team_id', 'wa', 'phone']);
        });
        Schema::table('chat_messages', function (Blueprint $t) {
            $t->string('ext', 255)->nullable()->change();
        });
        Schema::table('chat_messages', function (Blueprint $t) {
            // Id fail di Meta yang belum diambil. Meta simpan 7 hari sahaja.
            $t->string('media', 120)->nullable()->index();
            $t->unsignedTinyInteger('tries')->default(0);
            $t->string('mime', 80)->nullable();
            $t->string('title', 190)->nullable();
            // 2 sampai, 3 dibaca.
            $t->unsignedTinyInteger('step')->default(0);
            $t->index('ext');
        });
        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $t) {
            $t->dropIndex(['media']);
            $t->dropIndex(['ext']);
            $t->dropColumn(['media', 'tries', 'mime', 'title', 'step']);
        });
        Schema::table('chats', function (Blueprint $t) {
            $t->dropUnique(['team_id', 'wa', 'ext']);
            $t->dropUnique(['team_id', 'wa', 'phone']);
            $t->dropColumn(['wa', 'phone', 'asked_at']);
        });
    }
};
