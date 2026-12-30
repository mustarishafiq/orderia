<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\TwoStep;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Untuk admin tunggal yang hilang telefon dan kod simpanan. */
class TwoStepOff extends Command
{
    protected $signature = 'orderia:two-step-off {email : E-mail of the account that is locked out}';

    protected $description = 'Turn off two-step login for one account';

    public function handle(): int
    {
        $u = User::where('email', Str::lower($this->argument('email')))->first();
        if (! $u?->two_at) {
            $this->error($u ? 'Two-step login is not on for this account.' : 'No account uses this e-mail.');

            return self::FAILURE;
        }
        TwoStep::off($u);
        $this->info("Two-step login is off for $u->name. The password still works.");

        return self::SUCCESS;
    }
}
