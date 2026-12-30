<?php

namespace App\Console\Commands;

use App\Support\HookDesk;
use Illuminate\Console\Command;

class SendHooks extends Command
{
    protected $signature = 'webhooks:send';

    protected $description = 'Send waiting webhooks to other systems';

    public function handle(): int
    {
        $this->info(HookDesk::flush().' webhooks received.');

        return self::SUCCESS;
    }
}
