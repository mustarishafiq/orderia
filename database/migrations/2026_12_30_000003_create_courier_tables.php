<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Disulitkan. Token akses tahan beberapa jam, token kedua dipakai untuk minta yang baru.
            $t->text('access_token');
            $t->text('refresh_token')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->boolean('demo')->default(false);
            // Diisi bila EasyParcel tak lagi terima sambungan ni.
            $t->timestamp('broken_at')->nullable();
            $t->timestamps();
        });

        Schema::create('courier_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('token', 64);
            // Kunci sekali guna di pihak EasyParcel. Hantar semula dengan kunci sama tak akan dicaj dua kali.
            $t->uuid('key')->unique();
            $t->string('status', 10)->default('sending');
            $t->date('pickup_on');
            // Isi permintaan, disulitkan sebab ada nama dan alamat. Dibuang selepas dapat jawapan.
            $t->longText('body')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'token']);
        });

        Schema::create('shipments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('courier_batch_id')->constrained()->cascadeOnDelete();
            $t->string('status', 10)->default('pending');
            // 1 untuk tempahan yang masih berjalan, kosong untuk yang gagal atau batal. Satu order, satu sahaja yang berjalan.
            $t->unsignedTinyInteger('live')->nullable()->default(1);
            $t->string('courier', 20);
            $t->string('service_id', 20);
            $t->string('service', 120);
            $t->unsignedInteger('grams');
            $t->unsignedInteger('price');
            $t->unsignedInteger('cod')->default(0);
            $t->string('number', 40)->nullable()->index();
            $t->string('awb', 60)->nullable();
            $t->string('label_url', 500)->nullable();
            $t->string('track_url', 500)->nullable();
            $t->unsignedTinyInteger('track_code')->nullable();
            $t->string('track_text', 200)->nullable();
            $t->timestamp('track_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->string('error', 300)->nullable();
            $t->timestamps();
            $t->unique(['order_id', 'live']);
            $t->index(['team_id', 'status', 'checked_at']);
            $t->index('courier_batch_id');
        });

        Schema::table('orders', fn (Blueprint $t) => $t->unsignedInteger('courier_cost')->nullable());
        Schema::table('products', fn (Blueprint $t) => $t->unsignedInteger('grams')->default(0));
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('grams'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('courier_cost'));
        foreach (['shipments', 'courier_batches', 'courier_links'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
