<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppLink;
use App\Support\BuyerDesk;
use App\Support\Tenant;
use App\Support\WaDesk;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Berita daripada Meta: mesej sampai, dibaca atau gagal, dan balasan pembeli untuk inbox. */
class WhatsAppWebhook extends Controller
{
    /** Meta semak alamat ni sekali semasa admin mendaftarkannya. */
    public function verify(Request $r, string $hook)
    {
        $l = $this->link($hook);
        abort_unless($r->query('hub_mode') === 'subscribe' && hash_equals($l->verify, (string) $r->string('hub_verify_token')), 403);
        $l->update(['hook_at' => now()]);

        return response((string) $r->string('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function news(Request $r, string $hook): Response
    {
        $l = $this->link($hook);
        abort_unless(hash_equals('sha256='.hash_hmac('sha256', $r->getContent(), $l->secret), (string) $r->header('X-Hub-Signature-256')), 401);
        app(Tenant::class)->id = $l->team_id;
        $files = [];
        foreach ((array) $r->json('entry') as $e) {
            foreach ((array) ($e['changes'] ?? []) as $c) {
                $v = $c['value'] ?? [];
                if ((string) ($v['metadata']['phone_number_id'] ?? '') !== $l->phone_id) {
                    continue;
                }
                foreach (array_filter((array) ($v['statuses'] ?? []), 'is_array') as $s) {
                    BuyerDesk::moved($s) || WaDesk::status($s);
                }
                array_push($files, ...WaDesk::news($l, $v));
            }
        }

        // Meta tunggu jawapan cepat, jadi gambar dan fail diambil selepas ini.
        $files && app()->terminating(function () use ($l, $files) {
            app(Tenant::class)->id = $l->team_id;
            WaDesk::files($l, $files, 25);
        });

        return response('ok');
    }

    private function link(string $hook): WhatsAppLink
    {
        return WhatsAppLink::withoutGlobalScope('team')->where('hook', $hook)->where('demo', false)->firstOrFail();
    }
}
