<?php

namespace App\Console\Commands;

use App\Support\ChatDesk;
use App\Support\Market\MarketError;
use App\Support\Sub;
use App\Support\Tenant;
use Illuminate\Console\Command;

class SyncChats extends Command
{
    protected $signature = 'chats:sync';

    protected $description = 'Get new buyer chats from every connected marketplace shop';

    public function handle(Tenant $tenant): int
    {
        ChatDesk::tidy();
        foreach (ChatDesk::shops()->withoutGlobalScope('team')->whereNull('broken_at')->where('demo', false)->orderBy('chat_try_at')->get() as $s) {
            if (Sub::shut($s->team_id)) {
                continue;
            }
            $tenant->id = $s->team_id;
            try {
                $this->line("Shop $s->id: ".ChatDesk::pull($s).' messages');
            } catch (MarketError $e) {
                $this->warn("Shop $s->id: ".$e->getMessage());
            } catch (\Throwable $e) {
                // Satu kedai bermasalah tak patut halang kedai lain.
                report($e);
            }
        }
        $tenant->id = null;

        return self::SUCCESS;
    }
}
