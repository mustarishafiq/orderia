<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Peraturan pilih courier. Yang paling atas dan sepadan dipakai. Syarat yang kosong bermaksud semua.
        Schema::create('courier_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('rank')->default(0);
            $t->boolean('active')->default(true);
            $t->string('courier', 20);
            $t->json('states')->nullable();
            $t->json('pays')->nullable();
            $t->json('channels')->nullable();
            // Berat dalam gram, harga barang dalam sen. Kedua-dua hujung dikira sekali.
            $t->unsignedInteger('min_grams')->nullable();
            $t->unsignedInteger('max_grams')->nullable();
            $t->unsignedInteger('min_total')->nullable();
            $t->unsignedInteger('max_total')->nullable();
            $t->timestamps();
            $t->index(['team_id', 'active', 'rank']);
        });

        Schema::table('orders', function (Blueprint $t) {
            // Courier dipilih oleh Orderia, jadi boleh dipilih semula kalau alamat berubah.
            $t->boolean('courier_auto')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('courier_auto'));
        Schema::dropIfExists('courier_rules');
    }
};
