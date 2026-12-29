<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** MySQL buat indeks ini sendiri untuk setiap foreign key. SQLite dan PostgreSQL tidak, jadi senarai dan laporan jadi perlahan. */
return new class extends Migration
{
    private const LINKS = ['order_items' => ['order_id', 'product_id'], 'order_events' => ['order_id'], 'order_returns' => ['order_id'], 'return_items' => ['order_return_id', 'order_item_id'], 'orders' => ['cod_payout_id']];

    public function up(): void
    {
        $this->each(fn (Blueprint $t, string $c) => $t->index($c));
    }

    public function down(): void
    {
        $this->each(fn (Blueprint $t, string $c) => $t->dropIndex([$c]));
    }

    private function each(Closure $do): void
    {
        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        foreach (self::LINKS as $table => $cols) {
            Schema::table($table, function (Blueprint $t) use ($cols, $do) {
                foreach ($cols as $c) {
                    $do($t, $c);
                }
            });
        }
    }
};
