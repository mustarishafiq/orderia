<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\ApiKey;
use App\Models\CourierLink;
use App\Models\GatewayLink;
use App\Models\Hook;
use App\Models\InvoiceLink;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WhatsAppLink;
use App\Support\AutoDesk;
use App\Support\BuyerDesk;
use App\Support\Hours;
use App\Support\Photos;
use App\Support\Sub;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingController extends Controller
{
    public function index(Request $r)
    {
        $t = $r->user()->team;
        $p = AutoDesk::prefs($t);
        $auto = array_values(array_filter([$p['process']['on'] ? __('Process orders') : null, AutoDesk::rules($t)->isNotEmpty() ? __('Choose couriers') : null, $p['cancel']['on'] ? __('Cancel unpaid orders') : null]));

        return view('settings', ['auto' => $auto, 'api' => ['n' => ApiKey::count() + Hook::live()->count(), 'bad' => Hook::whereNotNull('broken_at')->exists()], 'jam' => Hours::of($t), 'team' => $r->user()->team, 'staff' => User::ours()->staff()->orderByDesc('active')->orderBy('name')->get(), 'link' => CourierLink::first(), 'ei' => InvoiceLink::mine(), 'gerbang' => GatewayLink::mine(), 'gudang' => Warehouse::open()->get(), 'wa' => WhatsAppLink::first(), 'plan' => BuyerDesk::plan($r->user()->team)]);
    }

    public function save(Request $r)
    {
        $r->merge(['phone' => telefon($r->input('phone')) ?: null]);
        $all = config('orderia.couriers');
        $d = $r->validate([
            'name' => 'required|string|max:80', 'phone' => ['nullable', 'regex:/^\d{8,15}$/'], 'address' => 'nullable|string|max:300', 'receipt' => 'nullable|string|max:200',
            'couriers' => 'required|array', 'couriers.*' => ['string', Rule::in(array_keys($all))], 'fee' => 'array', 'fee.*' => 'nullable|numeric|min:0|max:9999',
        ], ['couriers.required' => __('Choose at least one courier.')]);
        $mine = [];
        foreach ($d['couriers'] as $k) {
            $mine[$k] = isset($d['fee'][$k]) ? sen($d['fee'][$k]) : $all[$k]['fee'];
        }
        $team = $r->user()->team;
        $team->update(['name' => $d['name'], 'phone' => $d['phone'] ?? null, 'address' => $d['address'] ?? null, 'settings' => ['couriers' => $mine, 'receipt' => $d['receipt'] ?? null] + ($team->settings ?? [])]);

        return back()->with('ok', __('Saved.'));
    }

    public function addStaff(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:80', 'role' => ['required', Rule::in(User::ROLES)]]);
        $this->room($r);
        $u = User::create($d + ['team_id' => $r->user()->team_id, 'locale' => app()->getLocale()]);

        return redirect(route('settings').'#staff')->with('invite', ['name' => $u->name, 'url' => $u->newInvite()]);
    }

    private function room(Request $r): void
    {
        ($why = Sub::full($r->user()->team, 'staff')) && throw ValidationException::withMessages(['staff' => $why]);
    }

    public function saveStaff(Request $r, User $user)
    {
        // Login ejen diurus di halaman Komisen.
        abort_if($user->isAgent(), 404);
        self::guard($r, $user);
        $d = $r->validate(['name' => 'required|string|max:80', 'role' => ['required', Rule::in(User::ROLES)]]) + ['active' => $r->boolean('active')];
        if ($user->is($r->user()) && (! $d['active'] || $d['role'] !== 'admin')) {
            throw ValidationException::withMessages(['role' => __('You cannot remove your own admin access. Ask another admin.')]);
        }
        $d['active'] && ! $user->active && $this->room($r);
        $user->update($d);

        return redirect(route('settings').'#staff')->with('ok', __('Saved.'));
    }

    public function invite(Request $r, User $user)
    {
        abort_if(! $user->active || $user->isAgent(), 404);
        self::guard($r, $user);

        return redirect(route('settings').'#staff')->with('invite', ['name' => $user->name, 'url' => $user->newInvite()]);
    }

    /** Pemilik sistem hanya dilantik dari server, jadi admin lain tak boleh mengambil alih akaunnya. */
    public static function guard(Request $r, User $user): void
    {
        abort_if($user->operator && ! $user->is($r->user()), 403);
    }

    public function account(Request $r)
    {
        return view('account', ['me' => $r->user()]);
    }

    public function saveAccount(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:80', 'photo' => Photos::RULES, 'password' => 'nullable|string|min:8|max:200', 'current' => 'required_with:password|nullable|string']);
        $me = $r->user();
        // Nama ejen ditetapkan oleh kedai, sebab bayaran dan import guna nama tu.
        $d['name'] = $me->isAgent() ? $me->name : $d['name'];
        if (($d['password'] ?? null) && ! Hash::check((string) $d['current'], (string) $me->password)) {
            throw ValidationException::withMessages(['current' => __('The current password is wrong.')]);
        }
        $old = $me->photo;
        $new = Photos::store($r->file('photo'), 480);
        $me->update(array_filter(['name' => $d['name'], 'password' => $d['password'] ?? null, 'photo' => $new]));
        $new && Photos::drop($old);

        return back()->with('ok', __('Saved.'));
    }

    /** Boleh ditukar sebelum log masuk. */
    public function language(Request $r, string $locale)
    {
        abort_unless(isset(config('app.locales')[$locale]), 404);
        $r->user()?->update(['locale' => $locale]);
        cookie()->queue(cookie()->forever(SetLocale::COOKIE, $locale));

        return back();
    }
}
