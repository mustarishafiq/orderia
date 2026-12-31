<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Chat pembeli dari marketplace, disalin ke sini supaya semua kedai dijawab di satu tempat. */
    public function up(): void
    {
        Schema::table('market_shops', function (Blueprint $t) {
            $t->timestamp('chat_at')->nullable();
            $t->timestamp('chat_try_at')->nullable();
            // Chat perlukan kebenaran sendiri, jadi sebab gagalnya tak dicampur dengan order.
            $t->string('chat_error', 300)->nullable();
        });
        Schema::table('orders', function (Blueprint $t) {
            // Id pembeli di marketplace, untuk padankan order dengan chat.
            $t->string('ext_buyer', 40)->nullable();
            $t->index(['market_shop_id', 'ext_buyer']);
        });

        Schema::create('chats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('market_shop_id')->constrained()->cascadeOnDelete();
            // Kosong bila staf mulakan chat yang belum wujud di marketplace.
            $t->string('ext', 120)->nullable();
            $t->string('buyer', 40)->nullable();
            $t->string('name', 100);
            $t->text('photo')->nullable();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('last_ext', 120)->nullable();
            // Mesej terbaru, untuk senarai chat.
            $t->unsignedBigInteger('last_id')->nullable();
            $t->timestamp('last_at')->nullable();
            // Mesej pembeli paling awal yang belum dijawab.
            $t->timestamp('waiting_at')->nullable();
            $t->unsignedInteger('unread')->default(0);
            $t->timestamp('read_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->boolean('open')->default(true);
            $t->timestamps();
            $t->unique(['market_shop_id', 'ext']);
            $t->index(['market_shop_id', 'buyer']);
            $t->index(['team_id', 'waiting_at']);
            $t->index(['team_id', 'last_at']);
        });

        Schema::create('chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('chat_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ext', 120)->nullable();
            // buyer, shop, auto atau system
            $t->string('from', 8);
            $t->string('kind', 8);
            $t->text('text')->nullable();
            $t->text('url')->nullable();
            // Nombor order atau id produk pada kad. Untuk gambar kita sendiri, laluan failnya.
            $t->string('ref', 120)->nullable();
            $t->string('status', 8)->default('sent');
            $t->string('error', 300)->nullable();
            $t->string('token', 64)->nullable();
            $t->timestamp('sent_at');
            $t->timestamps();
            $t->unique(['chat_id', 'ext']);
            $t->unique(['chat_id', 'token']);
            $t->index(['chat_id', 'sent_at']);
        });

        Schema::create('chat_replies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('title', 40);
            $t->string('text', 1000);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_replies');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chats');
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['market_shop_id', 'ext_buyer']);
            $t->dropColumn('ext_buyer');
        });
        Schema::table('market_shops', fn (Blueprint $t) => $t->dropColumn(['chat_at', 'chat_try_at', 'chat_error']));
    }
};
