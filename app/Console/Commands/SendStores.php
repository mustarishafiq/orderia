<?php

namespace App\Console\Commands;

use App\Support\StoreDesk;
use Illuminate\Console\Command;

class SendStores extends Command
{
    protected $signature = 'stores:send';

    protected $description = 'Tell Shopify about shipped, paid and cancelled orders';

    public function handle(): int
    {
        $this->info(StoreDesk::flush().' orders updated.');
        StoreDesk::tidy();

        return self::SUCCESS;
    }
}
