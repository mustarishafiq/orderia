<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu baris sahaja: tetapan pemilik sistem. Selagi "on" tak dihidupkan, semua kedai percuma tanpa had.
        Schema::create('platform', function (Blueprint $t) {
            $t->id();
            $t->boolean('on')->default(false);
            $t->unsignedSmallInteger('trial_days')->default(14);
            $t->unsignedSmallInteger('grace_days')->default(7);
            $t->string('name', 120)->nullable();
            $t->string('reg_no', 60)->nullable();
            $t->string('address', 300)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('bank_name', 60)->nullable();
            $t->string('bank_account', 40)->nullable();
            $t->string('bank_holder', 120)->nullable();
            $t->unsignedInteger('receipts')->default(0);
            $t->timestamps();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name', 40);
            // Harga dalam sen. Tahunan kosong bermaksud bayar bulanan sahaja.
            $t->unsignedInteger('month');
            $t->unsignedInteger('year')->nullable();
            // Kosong bermaksud tiada had.
            $t->unsignedInteger('orders')->nullable();
            $t->unsignedSmallInteger('staff')->nullable();
            $t->unsignedSmallInteger('shops')->nullable();
            $t->boolean('open')->default(true);
            $t->timestamps();
        });
        // Akaun Billplz atau CHIP pemilik sistem, untuk menerima yuran kedai.
        Schema::create('billing_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 12);
            $t->string('account', 80)->nullable();
            $t->text('secret')->nullable();
            $t->text('sign')->nullable();
            $t->string('hook', 48)->unique();
            $t->boolean('test')->default(false);
            $t->boolean('demo')->default(false);
            $t->timestamp('ended_at')->nullable();
            $t->timestamp('broken_at')->nullable();
            $t->timestamp('sign_bad_at')->nullable();
            $t->string('failed', 300)->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('sub_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('plan_id')->constrained()->restrictOnDelete();
            $t->string('plan_name', 40);
            $t->unsignedSmallInteger('months');
            $t->unsignedInteger('amount');
            $t->string('status', 10)->default('open');
            // online: Billplz atau CHIP. bank: pindahan yang direkod pemilik. gift: masa percuma.
            $t->string('how', 10)->default('online');
            $t->foreignId('billing_link_id')->nullable()->constrained()->nullOnDelete();
            $t->string('ref', 80)->nullable();
            $t->string('url', 500)->nullable();
            $t->string('method', 10)->nullable();
            $t->boolean('test')->default(false);
            $t->timestamp('paid_at')->nullable();
            // Nombor resit, diberi bila duit masuk.
            $t->unsignedInteger('number')->nullable()->unique();
            $t->timestamp('from_at')->nullable();
            $t->timestamp('until_at')->nullable();
            // Tempoh yang dipotong awal sebab kedai naik pelan. Bakinya dah jadi hari tambahan.
            $t->timestamp('ended_at')->nullable();
            $t->unsignedSmallInteger('extra_days')->default(0);
            // Nilai dalam sen tempoh ni, termasuk baki yang dibawa dari pelan lama.
            $t->unsignedInteger('worth')->default(0);
            $t->string('note', 200)->nullable();
            // Duit masuk tapi jumlahnya lain, jadi tempoh tak ditambah.
            $t->string('problem', 10)->nullable();
            $t->timestamp('solved_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
            $t->unique(['billing_link_id', 'ref']);
            $t->index(['team_id', 'status', 'until_at']);
            $t->index(['status', 'paid_at']);
        });
        Schema::table('teams', function (Blueprint $t) {
            // free: percuma selamanya, dipakai untuk semua kedai yang dah ada. plan: ikut tempoh percuma dan bayaran.
            $t->string('sub', 8)->default('free');
            $t->timestamp('trial_ends_at')->nullable();
            $t->foreignId('wants_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $t->timestamp('blocked_at')->nullable();
            // Peringatan terakhir yang dah dihantar, supaya tak dihantar dua kali.
            $t->string('sub_told', 40)->nullable();
        });
        Schema::table('users', fn (Blueprint $t) => $t->boolean('operator')->default(false));

        DB::table('platform')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        // Cadangan untuk mula. Pemilik tukar nama, harga dan had sebelum dihidupkan.
        foreach ([['Lite', 4900, 49000, 500, 3, 1], ['Plus', 12900, 129000, 3000, 10, 5], ['Max', 29900, 299000, null, null, null]] as [$n, $m, $y, $o, $s, $k]) {
            DB::table('plans')->insert(['name' => $n, 'month' => $m, 'year' => $y, 'orders' => $o, 'staff' => $s, 'shops' => $k, 'open' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('operator'));
        Schema::table('teams', function (Blueprint $t) {
            $t->dropConstrainedForeignId('wants_plan_id');
            $t->dropColumn(['sub', 'trial_ends_at', 'blocked_at', 'sub_told']);
        });
        Schema::dropIfExists('sub_bills');
        Schema::dropIfExists('billing_links');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('platform');
    }
};
