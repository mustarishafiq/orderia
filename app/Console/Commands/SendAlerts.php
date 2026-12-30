<?php

namespace App\Console\Commands;

use App\Support\Nudge;
use Illuminate\Console\Command;

class SendAlerts extends Command
{
    protected $signature = 'alerts:send {--daily : Send the morning summary instead}';

    protected $description = 'Send notifications to the phones and email of staff who asked for them';

    public function handle(): int
    {
        $this->info(Nudge::run((bool) $this->option('daily')).' sent.');

        return self::SUCCESS;
    }
}
