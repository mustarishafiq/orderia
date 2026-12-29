<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->timestamp('returned_at')->nullable()->after('done_at'));

        Schema::create('order_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('token', 64)->nullable();
            $t->string('reason', 12);
            // waiting: tunggu parcel. refund: tunggu duit dipulangkan. Kemudian done atau cancelled.
            $t->string('status', 10);
            $t->boolean('parcel')->default(true);
            $t->unsignedInteger('refund')->default(0);
            $t->string('refund_ref', 100)->nullable();
            $t->string('tracking', 60)->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamp('received_at')->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'token']);
            $t->index(['team_id', 'status', 'id']);
        });

        Schema::create('return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('qty');
            // Diisi masa parcel disemak. Baki daripada qty bermaksud tak sampai.
            $t->unsignedInteger('good')->default(0);
            $t->unsignedInteger('damaged')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('order_returns');
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('returned_at'));
    }
};
