<?php

namespace App\Console\Commands;

use App\Models\MarketShop;
use App\Support\Market\MarketError;
use App\Support\MarketDesk;
use App\Support\Sub;
use App\Support\Tenant;
use Illuminate\Console\Command;

class SyncMarkets extends Command
{
    protected $signature = 'market:sync';

    protected $description = 'Get marketplace orders and send stock for every connected shop';

    public function handle(Tenant $tenant): int
    {
        foreach (MarketShop::withoutGlobalScope('team')->open()->whereNull('broken_at')->where('demo', false)->orderBy('synced_at')->get() as $s) {
            if (Sub::shut($s->team_id)) {
                continue;
            }
            $tenant->id = $s->team_id;
            try {
                $this->line("Shop $s->id: ".MarketDesk::sync($s).' orders');
            } catch (MarketError $e) {
                $this->warn("Shop $s->id: ".$e->getMessage());
            } catch (\Throwable $e) {
                // Satu kedai bermasalah tak patut halang kedai lain.
                report($e);
            }
        }
        $tenant->id = null;

        return self::SUCCESS;
    }
}
