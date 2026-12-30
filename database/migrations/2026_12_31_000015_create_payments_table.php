<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Akaun Billplz atau CHIP milik kedai. Akaun lama disimpan sampai bayaran yang masih terbuka selesai.
        Schema::create('gateway_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 12);
            // Billplz: collection ID. CHIP: brand ID.
            $t->string('account', 80)->nullable();
            $t->text('secret')->nullable();
            // Kunci untuk menyemak berita: X Signature Billplz, atau kunci awam CHIP.
            $t->text('sign')->nullable();
            $t->string('hook', 48)->unique();
            $t->boolean('test')->default(false);
            $t->boolean('demo')->default(false);
            // Order yang tak dibayar dibatalkan selepas sekian jam. 0 bermaksud tak dibatalkan.
            $t->unsignedSmallInteger('hours')->default(24);
            $t->timestamp('ended_at')->nullable();
            $t->timestamp('broken_at')->nullable();
            // Tandatangan berita tak sepadan dengan kunci yang diisi.
            $t->timestamp('sign_bad_at')->nullable();
            $t->string('failed', 300)->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->timestamps();
            $t->index(['team_id', 'ended_at']);
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('gateway_link_id')->constrained()->cascadeOnDelete();
            // Nombor bil di Billplz atau CHIP.
            $t->string('ref', 80)->nullable();
            $t->string('url', 500)->nullable();
            $t->unsignedInteger('amount');
            $t->string('status', 10)->default('open');
            $t->string('method', 10)->nullable();
            $t->boolean('test')->default(false);
            $t->timestamp('paid_at')->nullable();
            // Duit masuk yang perlu dilihat orang: lewat, dua kali, jumlah lain, atau order dah batal.
            $t->string('problem', 10)->nullable();
            $t->timestamp('solved_at')->nullable();
            $t->foreignId('solved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
            $t->unique(['gateway_link_id', 'ref']);
            $t->index(['team_id', 'status', 'paid_at']);
            $t->index(['status', 'checked_at']);
        });
        Schema::table('shopfronts', fn (Blueprint $t) => $t->boolean('online')->default(false));
        // Alamat halaman bayaran untuk pembeli.
        Schema::table('orders', fn (Blueprint $t) => $t->string('pay_key', 24)->nullable()->unique());

        // Tetapan lama yang menerima order berbayar patut menerima bayaran online juga.
        $more = fn (?array $p) => $p && array_intersect(['bank', 'paid'], $p) && ! in_array('online', $p, true) ? [...$p, 'online'] : null;
        foreach (DB::table('teams')->whereNotNull('settings')->get(['id', 'settings']) as $x) {
            $s = json_decode($x->settings, true);
            if ($new = $more($s['auto']['process']['pays'] ?? null)) {
                $s['auto']['process']['pays'] = $new;
                DB::table('teams')->where('id', $x->id)->update(['settings' => json_encode($s)]);
            }
        }
        foreach (DB::table('courier_rules')->whereNotNull('pays')->get(['id', 'pays']) as $x) {
            ($new = $more(json_decode($x->pays, true))) && DB::table('courier_rules')->where('id', $x->id)->update(['pays' => json_encode($new)]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropUnique(['pay_key']);
            $t->dropColumn('pay_key');
        });
        Schema::table('shopfronts', fn (Blueprint $t) => $t->dropColumn('online'));
        Schema::dropIfExists('payments');
        Schema::dropIfExists('gateway_links');
    }
};
