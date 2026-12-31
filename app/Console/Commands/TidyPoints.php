<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Support\PointDesk;
use App\Support\Tenant;
use Illuminate\Console\Command;

class TidyPoints extends Command
{
    protected $signature = 'points:tidy';

    protected $description = 'Give back points from unused codes, and expire points of customers who stopped buying';

    public function handle(Tenant $tenant): int
    {
        foreach (Team::whereNotNull('settings->points')->orderBy('id')->get() as $t) {
            $tenant->id = $t->id;
            try {
                $this->line("Shop $t->id: ".PointDesk::tidy($t).' changed');
            } catch (\Throwable $e) {
                // Satu kedai bermasalah tak patut halang kedai lain.
                report($e);
            }
        }
        $tenant->id = null;

        return self::SUCCESS;
    }
}
