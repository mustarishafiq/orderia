<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Sambungan cubaan yang dibuat sebelum sistem dibuka kepada orang ramai. Dalam production ia tak boleh terus hidup:
 * mesej akan ditanda terhantar dan e-Invois ditanda sah, sedangkan tiada apa yang keluar.
 */
class DemoEnd
{
    public static function run(): int
    {
        if (! app()->isProduction()) {
            return 0;
        }

        return DB::table('gateway_links')->where('demo', true)->whereNull('ended_at')->update(['ended_at' => now()])
            + DB::table('billing_links')->where('demo', true)->whereNull('ended_at')->update(['ended_at' => now()])
            + DB::table('whatsapp_links')->where('demo', true)->whereNull('broken_at')->update(['broken_at' => now()])
            + DB::table('einvoice_links')->where('mode', 'demo')->update(['mode' => null]);
    }
}
