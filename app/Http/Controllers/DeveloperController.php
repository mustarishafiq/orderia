<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use App\Models\Hook;
use App\Models\HookSend;
use App\Support\HookDesk;
use App\Support\HookUrl;
use App\Support\WooPlugin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Kunci API dan webhook kedai, untuk admin sahaja. */
class DeveloperController extends Controller
{
    public function index(Request $r)
    {
        $show = $r->query('show') === 'failed' ? 'failed' : 'all';

        return view('developer', [
            'keys' => ApiKey::latest('id')->get(), 'hooks' => Hook::orderBy('id')->get(), 'show' => $show, 'events' => HookDesk::events(),
            'sends' => HookSend::with('hook')->when($show === 'failed', fn ($q) => $q->where('status', 'failed'))->latest('id')->simplePaginate(15)->withQueryString(),
            'failed' => HookSend::where('status', 'failed')->count(), 'fresh' => HookDesk::fresh()->count(),
        ]);
    }

    public function guide()
    {
        return view('docs', ['events' => HookDesk::events()]);
    }

    /** Kod plugin memang terbuka, jadi orang yang membina laman web boleh memuat turunnya tanpa log masuk. */
    public function woo()
    {
        return response()->download(WooPlugin::zip(url('/')), WooPlugin::NAME.'-'.WooPlugin::version().'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function key(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:60', 'write' => 'required|in:0,1']);
        // Kunci ni boleh membaca nama dan alamat pelanggan tanpa log masuk, jadi pastikan orangnya betul.
        $this->sure($r);
        if (ApiKey::count() >= ApiKey::MAX) {
            throw ValidationException::withMessages(['name' => __('You have reached :n keys. Delete one that is no longer used.', ['n' => ApiKey::MAX])]);
        }
        [$k, $full] = ApiKey::issue($r->user(), $d['name'], (bool) $d['write']);

        return redirect()->route('developer')->with('key', ['id' => $k->id, 'name' => $k->name, 'full' => $full]);
    }

    public function dropKey(ApiKey $key)
    {
        $key->delete();

        return redirect()->route('developer')->with('ok', __('Key :n was deleted. It stopped working right away.', ['n' => $key->name]));
    }

    public function hook(Request $r)
    {
        $r->merge(['url' => trim((string) $r->string('url'))]);
        $url = $r->validate(['url' => 'required|string|max:500'])['url'];
        $events = $this->events($r);
        HookUrl::fine($url) || throw ValidationException::withMessages(['url' => __('Use a full public address that starts with https://, such as https://example.com/webhook.')]);
        $this->sure($r);
        if (Hook::count() >= Hook::MAX) {
            throw ValidationException::withMessages(['url' => __('You have reached :n webhooks. Delete one that is no longer used.', ['n' => Hook::MAX])]);
        }
        Hook::create(['url' => $url, 'events' => $events, 'secret' => HookDesk::secret()]);

        return redirect()->route('developer')->with('ok', __('Webhook added. Send a test to check that it arrives.'));
    }

    public function saveHook(Request $r, Hook $hook)
    {
        // Alamat tak boleh diubah di sini. Alamat baru ialah webhook baru, dan itu perlukan kata laluan.
        $hook->update(['events' => $this->events($r), 'active' => $r->boolean('active'), 'failing_at' => null, 'broken_at' => null]);
        $hook->active || HookDesk::stop($hook->id);

        return redirect()->route('developer')->with('ok', __('Saved.'));
    }

    public function dropHook(Hook $hook)
    {
        $hook->delete();

        return redirect()->route('developer')->with('ok', __('Webhook deleted.'));
    }

    public function secret(Hook $hook)
    {
        // Rahsia webhook yang dibuat sistem luar dipegang oleh sistem tu, jadi menukarnya di sini akan memutuskannya.
        abort_if($hook->api_key_id !== null, 404);
        $hook->update(['secret' => HookDesk::secret()]);

        return redirect()->route('developer')->with('ok', __('New secret made. Put it in your system so it accepts the next events.'));
    }

    public function test(Hook $hook)
    {
        $s = HookDesk::test($hook);

        return $s->status === 'sent' ? redirect()->route('developer')->with('ok', __(':h received the test.', ['h' => $hook->host()]))
            : redirect()->route('developer')->withErrors(['test' => __('The test did not arrive.').' '.$s->error]);
    }

    public function again(HookSend $send)
    {
        $ok = Hook::live()->whereKey($send->hook_id)->exists() && $send->event !== 'ping' && HookDesk::again(HookSend::whereKey($send->id));

        return $ok ? back()->with('ok', __('Sending it again.')) : back()->withErrors(['send' => __('Turn the webhook on first.')]);
    }

    public function all()
    {
        $n = HookDesk::again(HookDesk::fresh());

        return redirect()->route('developer')->with('ok', trans_choice(':n event is being sent again.|:n events are being sent again.', $n, ['n' => number_format($n)]));
    }

    /** @return list<string> */
    private function events(Request $r): array
    {
        return array_values($r->validate(['events' => 'required|array|min:1', 'events.*' => ['string', 'distinct', Rule::in(array_keys(HookDesk::events()))]], ['events.required' => __('Choose at least one event.')])['events']);
    }

    private function sure(Request $r): void
    {
        Hash::check(is_string($r->input('current')) ? $r->input('current') : '', (string) $r->user()->password) || throw ValidationException::withMessages(['current' => __('The current password is wrong.')]);
    }
}
