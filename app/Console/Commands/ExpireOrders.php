<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Support\AutoDesk;
use App\Support\Tenant;
use Illuminate\Console\Command;

class ExpireOrders extends Command
{
    protected $signature = 'orders:expire';

    protected $description = 'Cancel bank transfer orders that were never paid, for shops that turned this on';

    public function handle(Tenant $tenant): int
    {
        foreach (Team::where('settings->auto->cancel->on', true)->orderBy('id')->get() as $t) {
            $tenant->id = $t->id;
            try {
                $this->line("Shop $t->id: ".AutoDesk::expire($t).' cancelled');
            } catch (\Throwable $e) {
                // Satu kedai bermasalah tak patut halang kedai lain.
                report($e);
            }
        }
        $tenant->id = null;

        return self::SUCCESS;
    }
}
