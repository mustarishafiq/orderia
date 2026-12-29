<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Models\WhatsAppLink;
use App\Support\BuyerDesk;
use App\Support\Message\SendFailed;
use App\Support\Message\WhatsApp;
use App\Support\Tenant;
use Illuminate\Console\Command;

class SendMessages extends Command
{
    protected $signature = 'messages:send {--check : Also read the approval status of WhatsApp templates and delete old records}';

    protected $description = 'Send waiting WhatsApp messages and emails to buyers';

    public function handle(Tenant $tenant): int
    {
        if ($this->option('check')) {
            foreach (WhatsAppLink::withoutGlobalScope('team')->whereNull('broken_at')->where('demo', false)->get() as $l) {
                $tenant->id = $l->team_id;
                try {
                    WhatsApp::templates($l, BuyerDesk::prefs(Team::find($l->team_id))['lang']);
                } catch (SendFailed $e) {
                    $this->warn("Shop $l->team_id: ".$e->getMessage());
                }
            }
            $tenant->id = null;
            BuyerDesk::prune();
        }
        $this->info(BuyerDesk::flush().' messages sent.');

        return self::SUCCESS;
    }
}
