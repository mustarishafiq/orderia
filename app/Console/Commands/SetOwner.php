<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Hanya orang yang ada akses server boleh melantik pemilik sistem. */
class SetOwner extends Command
{
    protected $signature = 'orderia:owner {email : E-mail of an admin who already has an account} {--remove : Take the access away}';

    protected $description = 'Let an account manage plans, shops and subscription payments';

    public function handle(): int
    {
        $u = User::where('email', Str::lower($this->argument('email')))->first();
        if (! $u) {
            $this->error('No account uses this e-mail. Register it first.');

            return self::FAILURE;
        }
        if (! $this->option('remove') && ! $u->isAdmin()) {
            $this->error('This account is not a shop admin.');

            return self::FAILURE;
        }
        $u->forceFill(['operator' => ! $this->option('remove')])->save();
        // Kedai pemilik sendiri tak perlu membayar.
        $u->operator && $u->team->update(['sub' => 'free']);
        $this->info($u->operator ? "$u->name can now open ".route('owner') : "$u->name is no longer an owner.");

        return self::SUCCESS;
    }
}
