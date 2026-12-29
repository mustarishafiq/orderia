<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->boolean('bundle')->default(false));

        Schema::create('bundle_parts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bundle_id')->constrained('products')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('qty');
            $t->unique(['bundle_id', 'product_id']);
            $t->index('product_id');
        });

        // Barang sebenar di sebalik setiap baris order. Disalin masa order dibuat,
        // jadi ubah isi bundle tak mengubah stok yang dah ditempah.
        Schema::create('order_parts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('each');
            $t->unique(['order_item_id', 'product_id']);
            $t->index('product_id');
        });
        DB::table('order_parts')->insertUsing(['order_item_id', 'product_id', 'each'], DB::table('order_items')->whereNotNull('product_id')->selectRaw('id, product_id, 1'));

        Schema::create('imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 10);
            $t->string('name', 150);
            $t->string('status', 10)->default('draft');
            $t->json('map');
            $t->json('opts');
            $t->unsignedInteger('total')->default(0);
            $t->unsignedInteger('added')->default(0);
            $t->unsignedInteger('changed')->default(0);
            $t->unsignedInteger('skipped')->default(0);
            $t->unsignedInteger('bad')->default(0);
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->index(['team_id', 'kind', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['imports', 'order_parts', 'bundle_parts'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('bundle'));
    }
};
