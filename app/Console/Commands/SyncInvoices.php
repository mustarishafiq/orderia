<?php

namespace App\Console\Commands;

use App\Models\InvoiceLink;
use App\Support\InvoiceAsk;
use App\Support\InvoiceDesk;
use App\Support\Tenant;
use Illuminate\Console\Command;

class SyncInvoices extends Command
{
    protected $signature = 'einvoice:sync {--books : Also make the monthly e-Invoice and the refund notes for shops that turned this on}';

    protected $description = 'Send waiting e-Invoices to LHDN and read the results';

    public function handle(Tenant $tenant): int
    {
        $sent = $seen = $made = 0;
        foreach (InvoiceLink::withoutGlobalScope('team')->whereNotNull('mode')->whereNull('broken_at')->orderBy('id')->get() as $l) {
            $tenant->id = $l->team_id;
            // Masalah satu kedai tak patut menghalang kedai lain.
            try {
                $this->option('books') && $made += InvoiceDesk::books($l);
                $made += InvoiceAsk::run($l);
                $sent += InvoiceDesk::flush($l);
                $seen += InvoiceDesk::poll($l);
            } catch (\Throwable $e) {
                report($e);
                $this->warn("Shop $l->team_id: ".$e->getMessage());
            }
        }
        $tenant->id = null;
        $this->info("$made made, $sent sent, $seen updated.");

        return self::SUCCESS;
    }
}
