<?php

namespace App\Console\Commands;

use App\Support\BillDesk;
use Illuminate\Console\Command;

class SyncBilling extends Command
{
    protected $signature = 'billing:sync {--remind : Also email shops whose plan is ending}';

    protected $description = 'Check open subscription payments, and remind shops before their plan ends';

    public function handle(): int
    {
        BillDesk::sync();
        $this->option('remind') && $this->info(BillDesk::remind().' reminded.');

        return self::SUCCESS;
    }
}
