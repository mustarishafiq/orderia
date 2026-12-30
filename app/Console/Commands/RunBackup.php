<?php

namespace App\Console\Commands;

use App\Support\BackupDesk;
use Illuminate\Console\Command;

class RunBackup extends Command
{
    protected $signature = 'orderia:backup';

    protected $description = 'Copy the database and photos into one checked zip file';

    public function handle(): int
    {
        if (! ($b = BackupDesk::start())) {
            $this->warn('A backup is already running.');

            return self::SUCCESS;
        }
        BackupDesk::run($b);
        if ($b->status !== 'ok') {
            $this->error('Backup failed: '.BackupDesk::why($b->error));

            return self::FAILURE;
        }
        $this->info($b->path().' ('.$b->weight().')');
        $b->copy_error && $this->error("The copy outside this server failed: $b->copy_error");

        return $b->copy_error ? self::FAILURE : self::SUCCESS;
    }
}
