<?php

namespace App\Console\Commands;

use App\Models\ChatMessage;
use App\Models\Team;
use App\Models\WhatsAppLink;
use App\Support\Away;
use App\Support\ChatDesk;
use App\Support\Market\MarketError;
use App\Support\Sub;
use App\Support\Tenant;
use App\Support\WaDesk;
use Illuminate\Console\Command;

class SyncChats extends Command
{
    protected $signature = 'chats:sync';

    protected $description = 'Get new buyer chats from every connected marketplace shop, files sent by WhatsApp, and answer when the shop is closed';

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
        // Pembeli yang menulis waktu kedai tutup.
        foreach (Team::where('settings->hours->on', true)->get() as $t) {
            if (! Sub::shut($t->id)) {
                $tenant->id = $t->id;
                rescue(fn () => Away::run($t));
            }
        }
        // Gambar dan fail WhatsApp yang belum sempat diambil.
        foreach (WhatsAppLink::withoutGlobalScope('team')->whereNull('broken_at')->where('demo', false)->whereIn('team_id', ChatMessage::withoutGlobalScope('team')->whereNotNull('media')->where('tries', '<', 6)->select('team_id'))->get() as $l) {
            $tenant->id = $l->team_id;
            WaDesk::files($l);
        }
        $tenant->id = null;

        return self::SUCCESS;
    }
}
