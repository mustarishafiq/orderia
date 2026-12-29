<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\WhatsAppLink;
use App\Support\BuyerDesk;
use App\Support\Message\BuyerText;
use App\Support\Message\SendFailed;
use App\Support\Message\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Mesej WhatsApp dan email kepada pembeli: tetapan kedai dan rekod penghantarannya. */
class MessageController extends Controller
{
    private const LANGS = ['ms', 'en'];

    public function index(Request $r)
    {
        $show = $r->input('show') === 'failed' ? 'failed' : 'all';

        return view('messages.index', ['show' => $show, 'list' => Message::with('order')->when($show === 'failed', fn ($q) => $q->where('status', 'failed'))->latest('id')->simplePaginate(40)->withQueryString(),
            'failed' => Message::where('status', 'failed')->count(), 'fresh' => BuyerDesk::fresh()->count()]);
    }

    /** Hantar semula semua yang gagal sejak dua hari lepas. Yang lebih lama dah tak berguna untuk pembeli. */
    public function againAll()
    {
        $all = BuyerDesk::fresh()->with('order')->orderBy('id')->limit(500)->get();
        $n = $all->filter(fn ($m) => BuyerDesk::again($m))->count();
        if (! $n) {
            return back()->withErrors(['message' => __('None of these messages can be sent. Check the phone numbers and emails in the orders first.')]);
        }
        $say = trans_choice(':n message is on its way again.|:n messages are on their way again.', $n, ['n' => number_format($n)]);

        return back()->with('ok', $n < $all->count() ? $say.' '.__(':n could not be sent. Check their phone number or email.', ['n' => number_format($all->count() - $n)]) : $say);
    }

    public function again(Message $message)
    {
        return BuyerDesk::again($message) ? back()->with('ok', __('The message is on its way again.'))
            : back()->withErrors(['message' => __('This message cannot be sent. Check the phone number or email in the order first.')]);
    }

    public function settings(Request $r)
    {
        $t = $r->user()->team;
        $n = Message::where('created_at', '>=', now()->subDays(30))->toBase()->selectRaw('channel, status, count(*) as n')->groupBy('channel', 'status')->get();
        $sum = fn ($ch, $bad) => (int) $n->where('channel', $ch)->filter(fn ($x) => $bad ? $x->status === 'failed' : in_array($x->status, ['sent', 'delivered', 'read'], true))->sum('n');

        return view('messages.settings', ['team' => $t, 'wa' => WhatsAppLink::first(), 'p' => BuyerDesk::prefs($t), 'sum' => ['wa' => [$sum('wa', false), $sum('wa', true)], 'mail' => [$sum('mail', false), $sum('mail', true)]]]);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['lang' => ['required', Rule::in(self::LANGS)], 'reply' => 'nullable|email:rfc|max:190', 'on' => 'array']);
        $on = [];
        foreach (BuyerText::KINDS as $k) {
            foreach (array_keys(Message::CHANNELS) as $ch) {
                $on[$k][$ch] = ! empty($d['on'][$k][$ch]);
            }
        }
        $t = $r->user()->team;
        $t->update(['settings' => ['messages' => ['lang' => $d['lang'], 'reply' => $d['reply'] ?? null, 'on' => $on]] + ($t->settings ?? [])]);

        return back()->with('ok', __('Saved.'));
    }

    public function connect(Request $r)
    {
        if (WhatsApp::demo()) {
            $this->keep($r, ['phone_id' => '0', 'account_id' => '0', 'token' => 'demo', 'secret' => 'demo', 'name' => $r->user()->team->name, 'number' => null, 'demo' => true]);

            return back()->with('ok', __('Trial mode is on. Messages are recorded here but not sent.'));
        }
        $d = $r->validate(['phone_id' => ['required', 'regex:/^\d{5,30}$/'], 'account_id' => ['required', 'regex:/^\d{5,30}$/'], 'token' => 'required|string|max:1000|regex:/^\S+$/', 'secret' => ['required', 'regex:/^[0-9a-f]{32}$/']]);
        try {
            $l = $this->keep($r, WhatsApp::check($d['phone_id'], $d['account_id'], $d['token'], $d['secret']) + $d + ['demo' => false]);
        } catch (SendFailed $e) {
            return back()->withErrors(['wa' => $e->getMessage()])->withInput($r->only('phone_id', 'account_id'));
        }

        return $this->approve($r, $l, __('WhatsApp is connected.'));
    }

    /** Hantar templat yang belum ada, dan baca status yang lain. */
    public function templates(Request $r)
    {
        return $this->approve($r, WhatsAppLink::firstOrFail());
    }

    public function disconnect()
    {
        BuyerDesk::dropWaiting();
        WhatsAppLink::first()?->delete();

        return redirect()->route('notices')->with('ok', __('WhatsApp is disconnected.'));
    }

    public function test(Request $r)
    {
        $d = $r->validate(['channel' => ['required', Rule::in(array_keys(Message::CHANNELS))], 'kind' => ['required', Rule::in(BuyerText::KINDS)], 'to' => 'required|string|max:190']);
        $t = $r->user()->team;
        if ($d['channel'] === 'wa') {
            $d['to'] = telefon($d['to']);
            $l = WhatsAppLink::first();
            $why = ! $l?->works() ? __('Connect WhatsApp first.') : (! $l->approved($d['kind'], BuyerDesk::prefs($t)['lang']) ? __('Meta has not approved this message yet.') : null);
            $good = preg_match('/^\d{10,15}$/', $d['to']);
        } else {
            $why = BuyerDesk::mailReady() ? null : __('The email server is not set on this server yet. See the README.');
            $good = filter_var($d['to'], FILTER_VALIDATE_EMAIL);
        }
        if ($why || ! $good) {
            return back()->withErrors(['to' => $why ?? __('Check the phone number or email.')]);
        }
        BuyerDesk::test($t, $d['channel'], $d['kind'], $d['to']);

        return redirect()->route('messages')->with('ok', __('The sample is on its way. Reload this page to see whether it arrived.'));
    }

    private function approve(Request $r, WhatsAppLink $l, string $say = '')
    {
        try {
            WhatsApp::templates($l, BuyerDesk::prefs($r->user()->team)['lang'], true);
        } catch (SendFailed $e) {
            return redirect()->route('notices')->withErrors(['wa' => trim($say.' '.$e->getMessage())]);
        }

        return redirect()->route('notices')->with('ok', trim($say.' '.__('Meta has the messages now. Approval usually takes a few minutes.')));
    }

    private function keep(Request $r, array $d): WhatsAppLink
    {
        $l = WhatsAppLink::firstOrNew();
        // Mesej contoh tak boleh terlepas ke nombor sebenar, dan alamat webhook lama dikekalkan.
        $l->exists && $l->demo !== $d['demo'] && BuyerDesk::dropWaiting();
        $l->hook ??= Str::lower(Str::random(32));
        $l->verify ??= Str::random(32);
        $l->fill($d + ['user_id' => $r->user()->id, 'broken_at' => null])->save();

        return $l;
    }
}
