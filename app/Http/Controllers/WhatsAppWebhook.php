<?php

namespace App\Http\Controllers;

use App\Models\WhatsAppLink;
use App\Support\BuyerDesk;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Berita daripada Meta: mesej sampai, dibaca atau gagal, dan pembeli yang minta berhenti. */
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
        foreach ((array) $r->json('entry') as $e) {
            foreach ((array) ($e['changes'] ?? []) as $c) {
                $v = $c['value'] ?? [];
                if ((string) ($v['metadata']['phone_number_id'] ?? '') !== $l->phone_id) {
                    continue;
                }
                array_map(BuyerDesk::moved(...), array_filter((array) ($v['statuses'] ?? []), 'is_array'));
                array_map(BuyerDesk::replied(...), array_filter((array) ($v['messages'] ?? []), 'is_array'));
            }
        }

        return response('ok');
    }

    private function link(string $hook): WhatsAppLink
    {
        return WhatsAppLink::withoutGlobalScope('team')->where('hook', $hook)->where('demo', false)->firstOrFail();
    }
}
