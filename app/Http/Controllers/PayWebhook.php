<?php

namespace App\Http\Controllers;

use App\Models\GatewayLink;
use App\Models\Payment;
use App\Support\Pay\Gateway;
use App\Support\PayDesk;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Berita bayaran terus daripada Billplz atau CHIP. */
class PayWebhook extends Controller
{
    public function __invoke(Request $r, string $hook): Response
    {
        $l = GatewayLink::withoutGlobalScope('team')->where('hook', $hook)->where('demo', false)->whereNotNull('secret')->firstOrFail();
        app(Tenant::class)->id = $l->team_id;
        $g = Gateway::for($l);
        $f = $g->news($r);
        $p = ($ref = $f?->ref ?? $g->refIn($r)) ? Payment::where('gateway_link_id', $l->id)->where('ref', $ref)->with('link')->first() : null;
        if ($f) {
            $p && PayDesk::settle($p, $f);
            $l->sign_bad_at && $l->update(['sign_bad_at' => null]);

            return response('ok');
        }
        // Tandatangan tak sepadan. Mungkin kedai tersilap isi kuncinya, jadi tanya penyedia sendiri. Isi berita ni tak dipakai langsung.
        abort_unless($p, 401);
        $l->sign_bad_at || $l->update(['sign_bad_at' => now()]);
        PayDesk::check($p, 60);
        abort_unless($p->refresh()->status === 'paid', 401);

        return response('ok');
    }
}
