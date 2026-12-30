<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu baris setiap kedai: butiran penjual dan akaun MyInvois. Baris ni kekal walaupun sambungan diputuskan,
        // supaya nombor invois tak berulang.
        Schema::create('einvoice_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            // demo, sandbox atau production. Kosong bermaksud belum disambung.
            $t->string('mode', 10)->nullable();
            $t->text('client_id')->nullable();
            $t->text('client_secret')->nullable();
            $t->string('name', 150)->nullable();
            $t->string('tin', 14)->nullable();
            $t->string('id_type', 8)->default('BRN');
            $t->string('id_no', 20)->nullable();
            $t->string('sst', 35)->nullable();
            $t->char('msic', 5)->default('47912');
            $t->string('activity', 200)->nullable();
            $t->string('address', 300)->nullable();
            $t->string('postcode', 5)->nullable();
            $t->string('city', 50)->nullable();
            $t->string('state', 40)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email', 190)->nullable();
            // Jualan sebelum tarikh ni tak dikira.
            $t->date('since')->nullable();
            $t->boolean('auto')->default(true);
            $t->unsignedInteger('next_number')->default(1);
            $t->timestamp('checked_at')->nullable();
            $t->timestamp('broken_at')->nullable();
            $t->timestamps();
        });
        Schema::create('einvoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('mode', 10);
            $t->string('number', 50);
            // invoice, group (gabungan sebulan), refund (duit dipulangkan) atau credit (jualan tak jadi, tiada duit dipulangkan).
            $t->string('kind', 8);
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_return_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('einvoices')->nullOnDelete();
            // Kunci supaya satu sumber hanya ada satu dokumen hidup. Dikosongkan bila ditolak atau dibatalkan.
            $t->string('slot', 40)->nullable();
            $t->date('month')->nullable();
            $t->unsignedInteger('orders')->default(1);
            // Butiran penjual dan pembeli masa dokumen dibuat, disulitkan sebab ada nombor kad pengenalan.
            $t->longText('data');
            // Dalam sen. total dah tolak diskaun.
            $t->unsignedBigInteger('total');
            $t->unsignedBigInteger('discount')->default(0);
            $t->string('pay', 2)->nullable();
            $t->string('status', 10)->default('waiting');
            $t->string('submission_uid', 40)->nullable();
            $t->string('uuid', 40)->nullable();
            $t->string('long_id', 90)->nullable();
            $t->text('error')->nullable();
            $t->string('reason', 300)->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            // Sambungan putus semasa menghantar, jadi mesti dicari dulu sebelum dihantar semula.
            $t->boolean('unsure')->default(false);
            $t->timestamp('next_at')->nullable();
            foreach (['issued_at', 'sent_at', 'seen_at', 'validated_at', 'cancelled_at'] as $k) {
                $t->timestamp($k)->nullable();
            }
            $t->timestamps();
            $t->unique(['team_id', 'number']);
            $t->unique(['team_id', 'mode', 'slot']);
            $t->index(['team_id', 'mode', 'month']);
            $t->index(['status', 'next_at']);
        });
        Schema::create('einvoice_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('einvoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('amount');
            // Sama dengan mode selagi dokumennya hidup, jadi satu order tak boleh masuk dua invois.
            $t->string('live', 10)->nullable();
            $t->unique(['order_id', 'live']);
            $t->index('einvoice_id');
        });
        // Nombor cukai pembeli, disulitkan, supaya tak perlu ditaip setiap kali.
        Schema::table('customers', fn (Blueprint $t) => $t->text('tax')->nullable());
        Schema::table('orders', function (Blueprint $t) {
            $t->index(['team_id', 'paid_at']);
            $t->index(['team_id', 'done_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->dropIndex(['team_id', 'paid_at']);
            $t->dropIndex(['team_id', 'done_at']);
        });
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('tax'));
        Schema::dropIfExists('einvoice_orders');
        Schema::dropIfExists('einvoices');
        Schema::dropIfExists('einvoice_links');
    }
};
