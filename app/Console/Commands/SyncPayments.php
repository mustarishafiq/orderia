<?php

namespace App\Console\Commands;

use App\Models\GatewayLink;
use App\Support\PayDesk;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Sandaran kalau berita Billplz atau CHIP tertinggal, dan kerja menutup bil lama. */
class SyncPayments extends Command
{
    protected $signature = 'payments:sync';

    protected $description = 'Check open online payments and cancel unpaid orders for every connected shop';

    public function handle(Tenant $tenant): int
    {
        foreach (GatewayLink::withoutGlobalScope('team')->whereNotNull('secret')->distinct()->orderBy('team_id')->pluck('team_id') as $id) {
            $tenant->id = $id;
            try {
                PayDesk::sync();
            } catch (\Throwable $e) {
                // Satu kedai bermasalah tak patut halang kedai lain.
                report($e);
            }
        }
        $tenant->id = null;

        return self::SUCCESS;
    }
}
