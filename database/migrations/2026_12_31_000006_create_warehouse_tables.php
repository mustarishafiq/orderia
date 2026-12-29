<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            // Gudang paling atas ialah gudang utama.
            $t->unsignedInteger('rank')->default(0);
            $t->boolean('active')->default(true);
            // Alamat courier datang ambil parcel.
            $t->string('contact', 100)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('address', 300)->nullable();
            $t->string('postcode', 5)->nullable();
            $t->string('city', 60)->nullable();
            $t->string('state', 40)->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'name']);
        });

        // Stok sebenar setiap gudang. products.on_hand dan products.reserved ialah jumlah semuanya.
        Schema::create('stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('on_hand')->default(0);
            $t->unsignedInteger('reserved')->default(0);
            $t->string('shelf', 30)->nullable();
            $t->unique(['product_id', 'warehouse_id']);
            $t->index(['warehouse_id', 'on_hand']);
        });

        Schema::create('transfers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('token', 64)->nullable();
            $t->foreignId('from_id')->constrained('warehouses')->restrictOnDelete();
            $t->foreignId('to_id')->constrained('warehouses')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('receiver_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 10)->default('sent');
            $t->string('note', 200)->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'number']);
            $t->unique(['team_id', 'token']);
            $t->index(['team_id', 'status']);
        });
        Schema::create('transfer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('qty');
            $t->unsignedInteger('got')->nullable();
            $t->unique(['transfer_id', 'product_id']);
        });

        Schema::table('teams', fn (Blueprint $t) => $t->unsignedInteger('next_transfer')->default(1));
        foreach (['orders', 'stock_moves', 'pick_lists', 'purchases', 'purchase_receipts', 'order_returns', 'market_shops', 'users'] as $n) {
            Schema::table($n, fn (Blueprint $t) => $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete());
        }
        Schema::table('stock_moves', fn (Blueprint $t) => $t->foreignId('transfer_id')->nullable()->constrained()->nullOnDelete());

        // Kedai sedia ada: semua stok sekarang duduk dalam satu gudang.
        foreach (DB::table('teams')->orderBy('id')->get() as $team) {
            $set = json_decode($team->settings ?? '', true) ?: [];
            $at = array_intersect_key($set['pickup'] ?? [], array_flip(['phone', 'address', 'postcode', 'city', 'state']));
            $w = DB::table('warehouses')->insertGetId($at + ['team_id' => $team->id, 'name' => __('Main warehouse'), 'contact' => $set['pickup']['name'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('stocks')->insertUsing(['team_id', 'warehouse_id', 'product_id', 'on_hand', 'reserved', 'shelf'],
                DB::table('products')->where('team_id', $team->id)->where('bundle', false)->select('team_id', DB::raw((int) $w), 'id', 'on_hand', 'reserved', 'shelf'));
            // Order yang belum dapat stok belum ada gudang.
            DB::table('orders')->where('team_id', $team->id)->where(fn ($q) => $q->where('stock_held', true)->orWhere('status', '!=', 'new'))->update(['warehouse_id' => $w]);
            foreach (['stock_moves', 'pick_lists', 'purchases'] as $n) {
                DB::table($n)->where('team_id', $team->id)->update(['warehouse_id' => $w]);
            }
            DB::table('purchase_receipts')->whereIn('purchase_id', DB::table('purchases')->where('team_id', $team->id)->select('id'))->update(['warehouse_id' => $w]);
        }
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('shelf'));
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->string('shelf', 30)->nullable());
        DB::table('stocks')->whereNotNull('shelf')->orderByDesc('id')->each(fn ($s) => DB::table('products')->where('id', $s->product_id)->update(['shelf' => $s->shelf]));
        Schema::table('stock_moves', fn (Blueprint $t) => $t->dropConstrainedForeignId('transfer_id'));
        foreach (['orders', 'stock_moves', 'pick_lists', 'purchases', 'purchase_receipts', 'order_returns', 'market_shops', 'users'] as $n) {
            Schema::table($n, fn (Blueprint $t) => $t->dropConstrainedForeignId('warehouse_id'));
        }
        Schema::table('teams', fn (Blueprint $t) => $t->dropColumn('next_transfer'));
        foreach (['transfer_items', 'transfers', 'stocks', 'warehouses'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
