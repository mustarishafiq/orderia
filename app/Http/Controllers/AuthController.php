<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\Plan;
use App\Models\Platform;
use App\Models\PushDevice;
use App\Models\Team;
use App\Models\User;
use App\Support\Trail;
use App\Support\TwoStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login()
    {
        return view('auth.login');
    }

    public function enter(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::validate(['email' => Str::lower($d['email']), 'password' => $d['password'], 'active' => true])) {
            throw ValidationException::withMessages(['email' => __('Wrong e-mail or password.')]);
        }

        return $this->let($r, Auth::getLastAttempted(), 'login');
    }

    public function register(Request $r)
    {
        // Pelan yang dipilih di halaman harga dibawa sampai ke halaman langganan.
        $o = Platform::mine();

        return view('auth.register', ['days' => $o->on ? $o->trial_days : null, 'plan' => $o->on ? Plan::open()->find((int) $r->query('plan')) : null]);
    }

    public function signUp(Request $r)
    {
        $r->merge(['email' => Str::lower((string) $r->input('email')), 'phone' => telefon(is_string($r->input('phone')) ? $r->input('phone') : null) ?: null]);
        $d = $r->validate([
            'team' => 'required|string|max:80', 'name' => 'required|string|max:80', 'phone' => ['nullable', 'regex:/^\d{8,15}$/'],
            'email' => 'required|email|max:190|unique:users', 'password' => 'required|string|min:8|max:200',
        ]);
        $o = Platform::mine();
        $sub = $o->on ? ['sub' => 'plan', 'trial_ends_at' => $o->trial_days ? today()->addDays($o->trial_days + 1) : now(), 'wants_plan_id' => Plan::open()->find((int) $r->input('plan'))?->id, 'phone' => $d['phone'] ?? null] : [];
        $user = DB::transaction(function () use ($d, $sub) {
            $team = Team::create(['name' => $d['team'], 'settings' => ['guide' => ['on' => true]]] + $sub);

            return User::create(['team_id' => $team->id, 'role' => 'admin', 'locale' => app()->getLocale(), 'name' => $d['name'], 'email' => $d['email'], 'password' => $d['password']]);
        });
        Auth::login($user, true);
        $r->session()->regenerate();

        return redirect('/');
    }

    public function leave(Request $r)
    {
        // Orang lain mungkin guna peranti ni selepas ini.
        ($id = (int) $r->cookie(PushDevice::COOKIE)) && $r->user()?->devices()->whereKey($id)->delete();
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        cookie()->queue(cookie()->forget(PushDevice::COOKIE));

        return redirect()->route('login');
    }

    public function forgot()
    {
        return view('auth.forgot');
    }

    public function sendReset(Request $r)
    {
        $d = $r->validate(['email' => 'required|email']);
        Password::sendResetLink(['email' => Str::lower($d['email']), 'active' => true]);

        // Jawapan sama untuk semua, supaya orang luar tak boleh semak e-mel siapa yang wujud.
        return back()->with('ok', __('If that e-mail is registered, a link has been sent.'));
    }

    public function reset(Request $r, string $token)
    {
        return view('auth.password', ['action' => route('password.save'), 'token' => $token, 'email' => $r->query('email'), 'title' => __('New password')]);
    }

    public function saveReset(Request $r)
    {
        $d = $r->validate(['token' => 'required', 'email' => 'required|email', 'password' => 'required|string|min:8|max:200']);
        $d['password_confirmation'] = $d['password'];
        $d['email'] = Str::lower($d['email']);
        $ok = Password::reset($d, function (User $u, string $p) use ($r) {
            $u->forceFill(['password' => $p, 'remember_token' => Str::random(60)])->save();
            Trail::login($u, $r, 'reset');
        });
        if ($ok !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __('This link has expired or the e-mail does not match.')]);
        }

        return redirect()->route('login')->with('ok', __('Your password has been changed. Please log in.'));
    }

    public function invite(Request $r, string $token)
    {
        $u = $this->invited($token);
        app()->setLocale(SetLocale::chosen($r) ?? $u->preferredLocale());

        return view('auth.password', ['action' => route('invite', $token), 'token' => null, 'email' => $u->email, 'title' => __('Hi :u', ['u' => $u->name]), 'team' => $u->team->name]);
    }

    public function accept(Request $r, string $token)
    {
        $u = $this->invited($token);
        $u->locale = SetLocale::chosen($r) ?? $u->locale;
        app()->setLocale($u->preferredLocale());
        $r->merge(['email' => Str::lower((string) $r->input('email'))]);
        $d = $r->validate([
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($u->id)],
            'password' => 'required|string|min:8|max:200',
        ]);
        $u->forceFill($d + ['invite_hash' => null, 'invite_expires_at' => null, 'remember_token' => Str::random(60)])->save();
        // Orang lain mungkin masih masuk dalam browser ni.
        $r->session()->invalidate();

        return $this->let($r, $u, 'joined');
    }

    /** Kata laluan dah betul. Masuk terus, atau minta kod dulu kalau dua langkah dihidupkan. */
    private function let(Request $r, User $u, string $kind)
    {
        if ($u->two_at) {
            $r->session()->regenerate();
            $r->session()->put(TwoStep::WAITING, ['id' => $u->id, 'at' => now()->getTimestamp(), 'hash' => hash('sha256', (string) $u->password)]);

            return redirect()->route('login.code');
        }
        Auth::login($u, true);
        $r->session()->regenerate();
        Trail::login($u, $r, $kind);

        return redirect()->intended('/');
    }

    private function invited(string $token): User
    {
        return User::with('team')->where('invite_hash', hash('sha256', $token))->where('invite_expires_at', '>', now())->where('active', true)->firstOr(
            fn () => abort(404, __('This link has expired or was already used. Ask the admin for a new one.'))
        );
    }
}
