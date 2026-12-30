<?php

namespace App\Http\Controllers;

use App\Mail\AlertMail;
use App\Models\PushDevice;
use App\Models\User;
use App\Support\Bell;
use App\Support\BuyerDesk;
use App\Support\Nudge;
use App\Support\Push\WebPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AlertController extends Controller
{
    /** Dibaca semula setiap minit selagi halaman terbuka. */
    public function show(Request $r)
    {
        $b = Bell::of($r);

        return response()->json(['n' => $b->unread(), 'html' => view('components.loceng-isi', ['b' => $b])->render()])->header('Cache-Control', 'no-store');
    }

    /** Loceng dah dibuka. Tanda datang dari halaman, jadi yang masuk selepas itu kekal belum dilihat. */
    public function seen(Request $r)
    {
        $d = $r->validate(['seen' => 'present|array|max:80', 'seen.*' => 'array|size:2', 'seen.*.*' => 'integer|min:0']);
        $keys = array_filter($d['seen'], fn ($k) => preg_match('/^[a-z.0-9]{2,40}$/', (string) $k), ARRAY_FILTER_USE_KEY);
        Bell::see($r->user(), array_map(fn ($x) => array_map('intval', array_values($x)), $keys));

        return response()->noContent();
    }

    public function settings(Request $r)
    {
        $me = $r->user();

        return view('alerts', ['me' => $me, 'p' => Nudge::prefs($me), 'devices' => $me->devices()->latest('id')->get(), 'here' => (int) $r->cookie(PushDevice::COOKIE), 'key' => WebPush::keys()['public'], 'log' => BuyerDesk::mailDemo()]);
    }

    public function choose(Request $r)
    {
        $d = $r->validate(['on' => 'array', 'on.*' => ['string', Rule::in(Bell::GROUPS)]]);
        Bell::choose($r->user(), $d['on'] ?? []);

        return redirect()->route('alerts.settings')->with('ok', __('Saved.'));
    }

    /** Satu borang untuk setiap kad: telefon, email atau waktu senyap. */
    public function send(Request $r)
    {
        $d = $r->validate(['way' => ['required', Rule::in(['push', 'mail', 'quiet'])], 'on' => 'array', 'on.*' => ['string', Rule::in(Nudge::WAYS[$r->input('way')] ?? ['quiet'])]]);
        $me = $r->user();
        $p = Nudge::prefs($me);
        $fresh = $d['way'] === 'mail' && ! $p['mail'] && ! $me->devices()->exists();
        $p[$d['way']] = $d['way'] === 'quiet' ? ! empty($d['on']) : array_values($d['on'] ?? []);
        Bell::sending($me, $p);
        $fresh && self::restart($me);

        return redirect()->route('alerts.settings')->with('ok', __('Saved.'));
    }

    /** Peranti ni setuju menerima notis. */
    public function device(Request $r)
    {
        $d = $r->validate(['endpoint' => 'required|string|max:1000', 'keys.p256dh' => 'required|string|max:100', 'keys.auth' => 'required|string|max:40']);
        if (! WebPush::allowed($d['endpoint']) || ! WebPush::valid($d['keys']['p256dh'], $d['keys']['auth'])) {
            throw ValidationException::withMessages(['endpoint' => __('This browser cannot receive notifications from Orderia.')]);
        }
        $me = $r->user();
        $first = ! $me->devices()->exists() && ! Nudge::prefs($me)['mail'];
        $x = PushDevice::updateOrCreate(['hash' => hash('sha256', $d['endpoint'])], ['user_id' => $me->id, 'endpoint' => $d['endpoint'], 'p256dh' => $d['keys']['p256dh'], 'auth' => $d['keys']['auth'], 'name' => PushDevice::nameFrom($r), 'failed_at' => null]);
        // Had yang munasabah untuk seorang: yang paling lama digugurkan.
        $me->devices()->whereNotIn('id', $me->devices()->latest('updated_at')->latest('id')->limit(8)->pluck('id'))->delete();
        $first && self::restart($me);
        cookie()->queue(cookie()->forever(PushDevice::COOKIE, (string) $x->id));

        return response()->json(['id' => $x->id]);
    }

    public function forget(Request $r, int $device)
    {
        $r->user()->devices()->whereKey($device)->delete();

        return $r->expectsJson() ? response()->noContent() : redirect()->route('alerts.settings')->with('ok', __('Device removed.'));
    }

    public function test(Request $r)
    {
        $me = $r->user();
        if ($r->input('way') === 'mail') {
            try {
                Mail::to($me->email)->send(new AlertMail($me, __('Email notifications work'), null, []));
            } catch (\Throwable $e) {
                report($e);

                return back()->withErrors(['mail' => __('The email could not be sent. Check the email settings on the server.')]);
            }

            return back()->with('ok', __('Test sent to :to.', ['to' => $me->email]));
        }
        $n = Nudge::push($me, ['title' => __('Notifications work'), 'body' => __('This is how Orderia tells you when something needs you.'), 'url' => route('alerts.settings'), 'tag' => 'test']);

        return $n ? back()->with('ok', trans_choice('Test sent to 1 device.|Test sent to :n devices.', $n, ['n' => $n])) : back()->withErrors(['push' => __('The test could not be sent. Turn notifications off and on again on that device.')]);
    }

    /** Mula semula, supaya perkara lama tak dihantar serentak. */
    private static function restart(User $u): void
    {
        User::whereKey($u->id)->toBase()->update(['told' => null]);
    }
}
