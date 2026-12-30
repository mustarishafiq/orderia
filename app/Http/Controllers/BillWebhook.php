<?php

namespace App\Http\Controllers;

use App\Models\BillingLink;
use App\Models\SubBill;
use App\Support\BillDesk;
use App\Support\Pay\Gateway;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Berita yuran langganan terus daripada Billplz atau CHIP. */
class BillWebhook extends Controller
{
    public function __invoke(Request $r, string $hook): Response
    {
        $l = BillingLink::where('hook', $hook)->where('demo', false)->whereNotNull('secret')->firstOrFail();
        $g = Gateway::for($l);
        $f = $g->news($r);
        $b = ($ref = $f?->ref ?? $g->refIn($r)) ? SubBill::withoutGlobalScope('team')->where('billing_link_id', $l->id)->where('ref', $ref)->with('link')->first() : null;
        if ($f) {
            $b && BillDesk::settle($b, $f);
            $l->sign_bad_at && $l->update(['sign_bad_at' => null]);

            return response('ok');
        }
        // Tandatangan tak sepadan, jadi isi berita ni tak dipakai. Tanya penyedia sendiri.
        abort_unless($b, 401);
        $l->sign_bad_at || $l->update(['sign_bad_at' => now()]);
        BillDesk::check($b, 60);
        abort_unless($b->refresh()->status === 'paid', 401);

        return response('ok');
    }
}
