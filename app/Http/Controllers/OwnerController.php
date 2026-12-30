<?php

namespace App\Http\Controllers;

use App\Models\BillingLink;
use App\Models\GatewayLink;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Platform;
use App\Models\SubBill;
use App\Models\Team;
use App\Models\User;
use App\Support\BillDesk;
use App\Support\Pay\Gateway;
use App\Support\Pay\GatewayError;
use App\Support\Sub;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ruang pemilik sistem: kedai yang mendaftar, yuran, pelan dan tetapan.
 *
 * Pemilik hanya nampak nama kedai, admin dan jumlah penggunaan. Order dan pelanggan kedai tak boleh dibuka dari sini.
 */
class OwnerController extends Controller
{
    private const TABS = ['all', 'trial', 'paid', 'ended', 'free'];

    public function index(Request $r)
    {
        $tab = in_array($r->input('tab'), self::TABS, true) ? $r->input('tab') : 'all';
        $q = is_string($r->input('search')) ? Str::limit(trim($r->input('search')), 60, '') : '';
        $list = $this->tab($tab)->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereLike('name', "%$q%")->orWhereExists(fn ($u) => $u->from('users')->whereColumn('users.team_id', 'teams.id')->whereLike('email', "%$q%"))))
            ->orderByDesc('id')->paginate(30)->withQueryString();
        $ids = $list->getCollection()->pluck('id');

        return view('owner.index', ['tab' => $tab, 'search' => $q, 'list' => $list, 'o' => Platform::mine(),
            'n' => collect(self::TABS)->mapWithKeys(fn ($t) => [$t => $this->tab($t)->count()])->all(),
            'admin' => User::whereIn('team_id', $ids)->where('role', 'admin')->orderBy('id')->get()->unique('team_id')->keyBy('team_id'),
            'order' => $this->orders($ids->all()), 'sub' => $list->getCollection()->mapWithKeys(fn ($t) => [$t->id => Sub::of($t)]),
            'rm' => $this->monthly(), 'jumpa' => (int) $this->money()->where('paid_at', '>=', today()->subDays(29))->sum('amount')]);
    }

    private function tab(string $tab): Builder
    {
        $live = fn ($q) => $q->from('sub_bills')->whereColumn('sub_bills.team_id', 'teams.id')->where('status', 'paid')->whereRaw('coalesce(ended_at, until_at) > ?', [now()->toDateTimeString()]);
        $t = Team::query();

        return match ($tab) {
            'free' => $t->where('sub', 'free'),
            'paid' => $t->where('sub', 'plan')->whereExists($live),
            'trial' => $t->where('sub', 'plan')->whereNotExists($live)->where('trial_ends_at', '>', now()),
            'ended' => $t->where('sub', 'plan')->whereNotExists($live)->where(fn ($q) => $q->whereNull('trial_ends_at')->orWhere('trial_ends_at', '<=', now())),
            default => $t,
        };
    }

    /** Order 30 hari setiap kedai. @return array<int,int> */
    private function orders(array $ids): array
    {
        return Order::withoutGlobalScope('team')->whereIn('team_id', $ids)->whereNotIn('status', Order::VOID)->where('created_at', '>=', now()->subDays(30))->toBase()->selectRaw('team_id, count(*) as n')->groupBy('team_id')->pluck('n', 'team_id')->all();
    }

    /** Duit sebenar yang diterima. Bayaran ujian tak dikira, kecuali semasa mencuba. */
    private function money(): Builder
    {
        $try = (bool) BillingLink::mine()?->demo;

        return SubBill::withoutGlobalScope('team')->where('status', 'paid')->where('how', '!=', 'gift')->when(! $try, fn ($q) => $q->where('test', false));
    }

    /** Pendapatan sebulan daripada tempoh yang sedang berjalan. Yuran setahun dibahagi dua belas. */
    private function monthly(): int
    {
        return (int) $this->money()->live()->where('from_at', '<=', now())->get(['amount', 'months'])->sum(fn ($b) => $b->amount / max(1, $b->months));
    }

    public function show(Team $team)
    {
        return view('owner.show', ['t' => $team, 's' => Sub::of($team), 'used' => Sub::used($team), 'plans' => Plan::orderBy('month')->get(), 'o' => Platform::mine(),
            'admin' => User::where('team_id', $team->id)->where('role', 'admin')->orderByDesc('active')->orderBy('id')->get(),
            'bills' => SubBill::withoutGlobalScope('team')->where('team_id', $team->id)->where('status', 'paid')->orderByDesc('paid_at')->orderByDesc('id')->get()]);
    }

    /** Rekod pindahan bank, atau beri masa percuma. */
    public function record(Request $r, Team $team)
    {
        $d = $r->validate(['plan' => 'required|integer|exists:plans,id', 'months' => 'required|integer|min:1|max:36', 'how' => ['required', Rule::in(['bank', 'gift'])], 'amount' => 'nullable|required_if:how,bank|numeric|min:0.01|max:99999', 'note' => 'nullable|string|max:200'],
            ['amount.required_if' => __('Enter the amount you received.')]);
        $b = BillDesk::record($team, $r->user(), Plan::findOrFail($d['plan']), (int) $d['months'], $d['how'] === 'gift' ? 0 : sen($d['amount']), $d['how'], $d['note'] ?? null);

        return back()->with('ok', __('Recorded. :s is on the :p plan until :d.', ['s' => $team->name, 'p' => $b->plan_name, 'd' => tarikh(Sub::last($b->until_at))]));
    }

    /** Percuma selamanya, atau ikut pelan dengan tarikh tempoh percuma. */
    public function terms(Request $r, Team $team)
    {
        $d = $r->validate(['sub' => ['required', Rule::in(['free', 'plan'])], 'trial' => 'nullable|required_if:sub,plan|date|after:2020-01-01|before:2100-01-01'], ['trial.required_if' => __('Choose the last day of the free trial.')]);
        $team->update(['sub' => $d['sub']] + ($d['sub'] === 'plan' ? ['trial_ends_at' => now()->parse($d['trial'])->startOfDay()->addDay()] : []));

        return back()->with('ok', __('Saved.'));
    }

    public function pause(Request $r, Team $team)
    {
        abort_if($team->id === $r->user()->team_id, 404);
        $team->update(['blocked_at' => $team->blocked_at ? null : now()]);

        return back()->with('ok', $team->blocked_at ? __(':s is paused. Nobody there can log in.', ['s' => $team->name]) : __(':s is open again.', ['s' => $team->name]));
    }

    public function solve(Request $r, int $bill)
    {
        BillDesk::solve(SubBill::withoutGlobalScope('team')->findOrFail($bill), $r->input('do') === 'accept');

        return back()->with('ok', __('Marked as settled.'));
    }

    // ---------- yuran ----------

    public function bills()
    {
        return view('owner.bills', ['stuck' => SubBill::withoutGlobalScope('team')->stuck()->with('team')->orderBy('id')->get(), 'hari' => (int) $this->money()->where('paid_at', '>=', today()->startOfMonth())->sum('amount'), 'tahun' => (int) $this->money()->where('paid_at', '>=', today()->startOfYear())->sum('amount'),
            'cuba' => (bool) BillingLink::mine()?->test, 'list' => SubBill::withoutGlobalScope('team')->where('status', 'paid')->where('how', '!=', 'gift')->whereNull('problem')->with('team')->orderByDesc('paid_at')->orderByDesc('id')->paginate(40)]);
    }

    public function receipt(int $bill)
    {
        $b = SubBill::withoutGlobalScope('team')->whereNotNull('number')->findOrFail($bill);

        return view('billing.receipt', ['b' => $b, 't' => $b->team()->first(), 'o' => Platform::mine()]);
    }

    public function csv()
    {
        $q = SubBill::withoutGlobalScope('team')->where('status', 'paid')->where('how', '!=', 'gift')->with('team');

        return response()->streamDownload(function () use ($q) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\u{FEFF}");
            fputcsv($f, [__('Receipt'), __('Paid on'), __('Shop'), __('Plan'), __('Months'), __('Amount (RM)'), __('Paid with'), __('Reference'), __('Test')], escape: '');
            $safe = fn (string $s) => preg_match('/^[=+\-@\t\r]/', $s) ? "'$s" : $s;
            foreach ($q->lazyById(500) as $b) {
                fputcsv($f, [$b->number ? $b->receipt() : '', $b->paid_at->format('Y-m-d H:i'), $safe($b->team->name), $b->plan_name, $b->months, number_format($b->amount / 100, 2, '.', ''), $b->howName(), $safe((string) ($b->ref ?? $b->note)), $b->test ? __('Yes') : ''], escape: '');
            }
            fclose($f);
        }, 'subscriptions-'.today()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---------- pelan ----------

    public function plans()
    {
        return view('owner.plans', ['plans' => Plan::withCount(['bills as live' => fn ($q) => $q->withoutGlobalScope('team')->live()->where('from_at', '<=', now())])->orderBy('month')->orderBy('id')->get(), 'o' => Platform::mine()]);
    }

    public function savePlan(Request $r, ?Plan $plan = null)
    {
        $d = $r->validate(['name' => ['required', 'string', 'max:40', Rule::unique('plans')->ignore($plan)], 'month' => 'required|numeric|min:1|max:99999', 'year' => 'nullable|numeric|min:1|max:999999',
            'orders' => 'nullable|integer|min:1|max:10000000', 'staff' => 'nullable|integer|min:1|max:10000', 'shops' => 'nullable|integer|min:0|max:10000']);
        $d = array_map(fn ($v) => $v === '' ? null : $v, $d);
        $open = $r->boolean('open');
        if (! $open && Platform::running() && ! Plan::open()->when($plan, fn ($q) => $q->whereKeyNot($plan->id))->exists()) {
            throw ValidationException::withMessages(['open' => __('Keep at least one plan on offer.')]);
        }
        ($plan ?? new Plan)->fill(['month' => sen($d['month']), 'year' => isset($d['year']) ? sen($d['year']) : null, 'open' => $open] + $d + ['orders' => null, 'staff' => null, 'shops' => null])->save();

        return redirect()->route('owner.plans')->with('ok', __('Saved.'));
    }

    public function dropPlan(Plan $plan)
    {
        if ($plan->bills()->withoutGlobalScope('team')->exists() || (Platform::running() && ! Plan::open()->whereKeyNot($plan->id)->exists())) {
            throw ValidationException::withMessages(['plan' => __('This plan is in use. Take it off offer instead.')]);
        }
        $plan->delete();

        return redirect()->route('owner.plans')->with('ok', __('Plan deleted.'));
    }

    // ---------- tetapan ----------

    public function settings()
    {
        $l = BillingLink::mine();

        return view('owner.settings', ['o' => Platform::mine(), 'l' => $l, 'demo' => Gateway::demoOn(), 'hook' => $l && Gateway::hook($l), 'free' => Team::where('sub', 'free')->count()]);
    }

    public function save(Request $r)
    {
        $r->merge(['phone' => telefon($r->input('phone')) ?: null]);
        $d = $r->validate(['trial_days' => 'required|integer|min:0|max:365', 'grace_days' => 'required|integer|min:0|max:60', 'name' => 'nullable|string|max:120', 'reg_no' => 'nullable|string|max:60', 'address' => 'nullable|string|max:300', 'phone' => ['nullable', 'regex:/^\d{8,15}$/'], 'email' => 'nullable|email|max:190',
            'bank_name' => 'nullable|required_with:bank_account|string|max:60', 'bank_account' => ['nullable', 'regex:/^[\d -]{5,40}$/'], 'bank_holder' => 'nullable|required_with:bank_account|string|max:120']);
        Platform::mine()->update($d);

        return back()->with('ok', __('Saved.'));
    }

    /** Hidup atau matikan langganan untuk semua kedai. */
    public function power(Request $r)
    {
        $p = Platform::mine();
        if (! $p->on) {
            if (! Plan::open()->exists()) {
                throw ValidationException::withMessages(['on' => __('Put at least one plan on offer first.')]);
            }
            if (! $p->banks() && ! BillingLink::mine()) {
                throw ValidationException::withMessages(['on' => __('Connect a payment account or add your bank account first, so shops can pay you.')]);
            }
        }
        $p->update(['on' => ! $p->on]);

        return back()->with('ok', $p->on ? __('Subscriptions are on. New shops start with a free trial.') : __('Subscriptions are off. Every shop is free with no limits.'));
    }

    public function connect(Request $r)
    {
        $l = new BillingLink(['user_id' => $r->user()->id, 'hook' => Str::lower(Str::random(40))]);
        if ($r->input('kind') === 'demo' && Gateway::demoOn()) {
            $l->fill(['kind' => 'billplz', 'demo' => true, 'test' => true, 'secret' => 'demo']);
        } else {
            $d = array_map('trim', $r->validate(['kind' => ['required', Rule::in(array_keys(GatewayLink::KINDS))], 'mode' => ['required', Rule::in(['live', 'test'])], 'secret' => 'required|string|max:300', 'account' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'], 'sign' => 'nullable|required_if:kind,billplz|string|max:300'],
                ['account.regex' => __('This ID does not look right. Copy it again.'), 'sign.required_if' => __('Enter the X Signature key too.')]));
            $l->fill(['kind' => $d['kind'], 'test' => $d['mode'] === 'test', 'secret' => $d['secret'], 'account' => $d['account'], 'sign' => $d['kind'] === 'billplz' ? $d['sign'] : null]);
            try {
                Gateway::for($l)->check();
            } catch (GatewayError $e) {
                return back()->withErrors(['secret' => $e->getMessage()])->withInput($r->except('secret', 'sign'));
            }
        }
        DB::transaction(function () use ($l) {
            ($old = BillingLink::mine()) && BillDesk::end($old);
            $l->save();
        });

        return back()->with('ok', $l->demo ? __('Trial mode is on. No money moves.') : ($l->test ? __(':g connected in test mode. Only you can pay with it.', ['g' => $l->name()]) : __(':g connected. Shops can pay online now.', ['g' => $l->name()])));
    }

    public function disconnect()
    {
        ($l = BillingLink::mine()) && BillDesk::end($l);

        return back()->with('ok', __('Disconnected. Shops can no longer pay online.'));
    }
}
