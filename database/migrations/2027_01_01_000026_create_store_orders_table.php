<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kedai Shopify. Tak macam marketplace, kedai sendiri yang pilih courier, jadi ordernya order biasa
     * dengan satu rekod sebelah yang ingat apa yang Shopify dah tahu.
     */
    public function up(): void
    {
        Schema::table('market_shops', function (Blueprint $t) {
            $t->string('domain', 100)->nullable()->index();
            // Lokasi Shopify yang stoknya dihantar, dan semua pilihannya.
            $t->string('place', 32)->nullable();
            $t->json('places')->nullable();
            // Buka: Orderia yang beritahu pembeli. Tutup: Shopify yang email.
            $t->boolean('tell')->default(false);
        });

        Schema::create('store_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('market_shop_id')->constrained()->cascadeOnDelete();
            $t->string('ref', 32);
            $t->string('name', 60)->index();
            $t->string('money', 24)->nullable();
            // Cap alamat dan barang yang terakhir dibaca, untuk tahu kalau pembeli atau kedai ubah di Shopify.
            $t->json('seen');
            // Parcel yang dah dicatat di Shopify, dan nombor tracking yang dah dihantar.
            $t->json('parcels')->nullable();
            $t->string('tracking', 60)->nullable();
            $t->timestamp('fulfilled_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            // Ada berita untuk Shopify.
            $t->timestamp('due_at')->nullable()->index();
            $t->unsignedTinyInteger('tries')->default(0);
            $t->string('problem', 12)->nullable();
            $t->string('error', 300)->nullable();
            // Shopify minta data pembeli dibuang selepas order ni selesai.
            $t->boolean('forget')->default(false);
            $t->timestamps();
            $t->unique(['market_shop_id', 'ref']);
            $t->index(['team_id', 'problem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_orders');
        Schema::table('market_shops', function (Blueprint $t) {
            $t->dropIndex(['domain']);
            $t->dropColumn(['domain', 'place', 'places', 'tell']);
        });
    }
};
