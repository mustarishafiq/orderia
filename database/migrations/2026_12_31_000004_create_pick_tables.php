<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pick_lists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('number');
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'number']);
        });

        // Berapa yang dah diambil. Yang perlu diambil dikira terus daripada order, jadi order batal terus keluar.
        Schema::create('pick_ticks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pick_list_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('qty');
            $t->timestamps();
            $t->unique(['pick_list_id', 'product_id']);
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('pick_list_id')->nullable()->index()->constrained()->nullOnDelete();
            // Setiap imbasan mencari dengan kod ni.
            $t->index(['team_id', 'tracking']);
            $t->index(['team_id', 'ext']);
            $t->index(['team_id', 'packed_at']);
        });
        Schema::table('teams', fn (Blueprint $t) => $t->unsignedInteger('next_pick')->default(1));
        Schema::table('products', function (Blueprint $t) {
            $t->string('barcode', 60)->nullable();
            $t->string('shelf', 30)->nullable();
            $t->unique(['team_id', 'barcode']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->dropUnique(['team_id', 'barcode']);
            $t->dropColumn(['barcode', 'shelf']);
        });
        Schema::table('teams', fn (Blueprint $t) => $t->dropColumn('next_pick'));
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['team_id', 'tracking']);
            $t->dropIndex(['team_id', 'ext']);
            $t->dropIndex(['team_id', 'packed_at']);
            $t->dropConstrainedForeignId('pick_list_id');
        });
        Schema::dropIfExists('pick_ticks');
        Schema::dropIfExists('pick_lists');
    }
};
