<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kedai online: satu untuk setiap kedai.
        Schema::create('shopfronts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('slug', 30)->unique();
            $t->boolean('open')->default(false);
            $t->string('intro', 200)->nullable();
            $t->string('banner', 80)->nullable();
            $t->boolean('cod')->default(true);
            $t->boolean('bank')->default(false);
            $t->string('bank_name', 60)->nullable();
            $t->string('bank_account', 30)->nullable();
            $t->string('bank_holder', 100)->nullable();
            $t->boolean('deliver')->default(true);
            $t->boolean('pickup')->default(false);
            $t->timestamps();
        });
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('shop')->default(true);
            $t->string('category', 40)->nullable();
            $t->string('about', 1000)->nullable();
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->boolean('from_shop')->default(false);
            // Gambar resit pindahan yang pembeli hantar.
            $t->string('proof', 80)->nullable();
            $t->timestamp('proof_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['from_shop', 'proof', 'proof_at']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['shop', 'category', 'about']));
        Schema::dropIfExists('shopfronts');
    }
};
