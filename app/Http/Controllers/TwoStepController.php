<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Trail;
use App\Support\TwoStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class TwoStepController extends Controller
{
    /** Kod salah yang dibenarkan untuk satu akaun dalam 15 minit, dari mana-mana tempat. */
    private const TRIES = 8;

    private const WAIT = 900;

    // ---------- semasa log masuk ----------

    public function ask(Request $r)
    {
        return $this->waiting($r) ? view('auth.code', ['backup' => $r->boolean('backup')]) : redirect()->route('login');
    }

    public function enter(Request $r)
    {
        $u = $this->waiting($r);
        if (! $u) {
            return redirect()->route('login')->withErrors(['email' => __('That took too long. Enter your password again.')]);
        }
        $code = $r->validate(['code' => 'required|string|max:40'])['code'];
        $key = "two|$u->id";
        // Dikira sebelum disemak, supaya banyak permintaan serentak tak melepasi had.
        if (RateLimiter::tooManyAttempts($key, self::TRIES) || ($n = RateLimiter::hit($key, self::WAIT)) > self::TRIES) {
            throw ValidationException::withMessages(['code' => __('Too many wrong codes. Try again in :n minutes.', ['n' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])]);
        }
        if (! ($how = TwoStep::use($u, $code))) {
            $n === self::TRIES && Trail::login($u, $r, 'paused');
            throw ValidationException::withMessages(['code' => $r->boolean('backup') ? __('This backup code is wrong or was already used.') : __('Wrong code. Use the newest one in the app.')]);
        }
        RateLimiter::clear($key);
        $r->session()->forget(TwoStep::WAITING);
        Auth::login($u->refresh(), true);
        $r->session()->regenerate();
        Trail::login($u, $r, $how === 'backup' ? 'backup' : 'login');
        if ($how === 'backup') {
            return redirect()->route('two')->with('ok', trans_choice('You used a backup code. :n is left.|You used a backup code. :n are left.', count($u->two_codes), ['n' => count($u->two_codes)]));
        }

        return redirect()->intended('/');
    }

    private function waiting(Request $r): ?User
    {
        $w = $r->session()->get(TwoStep::WAITING);
        $u = $w && $w['at'] > now()->subMinutes(TwoStep::MINUTES)->getTimestamp() ? User::where('active', true)->whereNotNull('two_at')->find($w['id']) : null;

        // Kata laluan yang ditukar selepas langkah pertama membatalkan langkah tu.
        return $u && hash_equals($w['hash'], hash('sha256', (string) $u->password)) ? $u : null;
    }

    // ---------- akaun sendiri ----------

    public function show(Request $r)
    {
        $me = $r->user();
        $new = null;
        if (! $me->two_at) {
            $new = $r->session()->get('two.new') ?? tap(TwoStep::secret(), fn ($s) => $r->session()->put('two.new', $s));
        }

        return view('two', ['me' => $me, 'new' => $new, 'must' => TwoStep::must($me), 'uri' => $new ? TwoStep::uri($me, $new) : null]);
    }

    public function on(Request $r)
    {
        $me = $r->user();
        $secret = $r->session()->get('two.new');
        if ($me->two_at || ! $secret) {
            return redirect()->route('two');
        }
        $d = $r->validate(['code' => 'required|string|max:20', 'current' => 'required|string|max:200']);
        $this->mine($r);
        $step = TwoStep::match($secret, $d['code']) ?? throw ValidationException::withMessages(['code' => __('Wrong code. Use the newest one in the app.')]);
        $r->session()->forget('two.new');

        return redirect()->route('two')->with('codes', TwoStep::on($me, $secret, $step, $d['current']));
    }

    public function codes(Request $r)
    {
        abort_unless((bool) $r->user()->two_at, 404);
        $this->mine($r);
        Trail::note('access', 'two', 'codes', $r->user());

        return redirect()->route('two')->with('codes', TwoStep::codes($r->user()));
    }

    public function off(Request $r)
    {
        $me = $r->user();
        abort_unless((bool) $me->two_at, 404);
        $this->mine($r);
        if (TwoStep::must($me)) {
            throw ValidationException::withMessages(['current' => __('Your shop requires two-step login, so it cannot be turned off.')]);
        }
        TwoStep::off($me);

        return redirect()->route('two')->with('ok', __('Two-step login is off.'));
    }

    // ---------- admin ----------

    public function need(Request $r)
    {
        $on = $r->boolean('two');
        if ($on && ! $r->user()->two_at) {
            return redirect()->route('two')->withErrors(['two' => __('Turn it on for yourself first, then you can require it for your staff.')]);
        }
        $t = $r->user()->team;
        $t->update(['settings' => ['two' => $on] + ($t->settings ?? [])]);

        return redirect(route('settings').'#staff')->with('ok', $on ? __('Staff without two-step login will be asked to set it up now.') : __('Two-step login is optional again.'));
    }

    /** Telefon hilang dan kod simpanan pun tiada. */
    public function reset(Request $r, User $user)
    {
        abort_if($user->is($r->user()) || ! $user->two_at, 404);
        SettingController::guard($r, $user);
        $this->mine($r);
        TwoStep::off($user);

        return back()->with('ok', __('Two-step login is off for :n.', ['n' => $user->name]));
    }

    private function mine(Request $r): void
    {
        if (! Hash::check(is_string($r->input('current')) ? $r->input('current') : '', (string) $r->user()->password)) {
            throw ValidationException::withMessages(['current' => __('The current password is wrong.')]);
        }
    }
}
