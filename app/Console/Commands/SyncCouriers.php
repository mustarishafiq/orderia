<?php

namespace App\Console\Commands;

use App\Models\CourierLink;
use App\Support\Courier\CourierError;
use App\Support\ShipDesk;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Sandaran kalau webhook tertinggal. */
class SyncCouriers extends Command
{
    protected $signature = 'courier:sync';

    protected $description = 'Get tracking numbers and parcel progress for every connected shop';

    public function handle(Tenant $tenant): int
    {
        foreach (CourierLink::withoutGlobalScope('team')->whereNull('broken_at')->where('demo', false)->pluck('team_id') as $id) {
            $tenant->id = $id;
            try {
                $this->line("Shop $id: ".ShipDesk::sync().' updated');
            } catch (CourierError $e) {
                $this->warn("Shop $id: ".$e->getMessage());
            } catch (\Throwable $e) {
                // Satu kedai bermasalah tak patut halang kedai lain.
                report($e);
            }
        }
        $tenant->id = null;

        return self::SUCCESS;
    }
}
