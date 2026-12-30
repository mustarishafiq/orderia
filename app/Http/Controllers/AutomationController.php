<?php

namespace App\Http\Controllers;

use App\Models\CourierRule;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Product;
use App\Models\Team;
use App\Support\AutoDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AutomationController extends Controller
{
    public function index(Request $r)
    {
        $t = $r->user()->team;
        $p = AutoDesk::prefs($t);
        $did = fn (string $kind, string $at) => OrderEvent::where('kind', $kind)->whereNull('user_id')->whereNotNull('note')->whereHas('order', fn ($q) => $q->where($at, '>=', today())->when($at === 'cancelled_at', fn ($q) => $q->whereNull('ext')))->count();

        return view('settings.automation', [
            'p' => $p, 'rules' => CourierRule::orderBy('rank')->orderBy('id')->get(), 'couriers' => $t->couriers(), 'usual' => AutoDesk::usual($t), 'channels' => self::channels($p['process']['skip']),
            'waiting' => $p['process']['on'] ? AutoDesk::fit($p['process'])->count() : 0, 'late' => AutoDesk::unpaid($p['cancel']['days'])->count(),
            'today' => ['courier' => $did('courier', 'created_at'), 'process' => $did('processing', 'processed_at'), 'cancel' => $did('cancelled', 'cancelled_at')],
        ]);
    }

    public function process(Request $r)
    {
        $t = $r->user()->team;
        $p = AutoDesk::prefs($t)['process'];
        if ($r->boolean('flip')) {
            AutoDesk::save($t, 'process', ['on' => $r->boolean('on')] + $p);

            return back()->with('ok', $r->boolean('on') ? __('On. Orders that are ready now move by themselves.') : __('Off. Orders wait for you to process them.'));
        }
        $show = array_keys(self::channels($p['skip']));
        $d = $r->validate(['channels' => 'required|array', 'channels.*' => ['string', Rule::in($show)], 'pays' => 'required|array', 'pays.*' => ['string', Rule::in(Order::PAY)], 'max' => 'nullable|numeric|min:0.01|max:999999'],
            ['channels.required' => __('Choose at least one channel.'), 'pays.required' => __('Choose at least one kind of payment.')]);
        AutoDesk::save($t, 'process', ['on' => true, 'skip' => array_values(array_diff($show, $d['channels'])), 'pays' => array_values(array_intersect(Order::PAY, $d['pays'])), 'max' => isset($d['max']) ? sen($d['max']) : null]);

        return back()->with('ok', __('Saved.'));
    }

    public function catchUp(Request $r)
    {
        $n = AutoDesk::catchUp($r->user()->team, $r->user());

        return back()->with('ok', trans_choice(':n order moved to processing.|:n orders moved to processing.', $n, ['n' => number_format($n)]));
    }

    public function cancel(Request $r)
    {
        $d = $r->validate(['days' => 'required|integer|min:1|max:30']);
        AutoDesk::save($r->user()->team, 'cancel', ['on' => $r->boolean('on'), 'days' => (int) $d['days']]);

        return back()->with('ok', __('Saved.'));
    }

    public function usual(Request $r)
    {
        $t = $r->user()->team;
        AutoDesk::save($t, 'courier', $r->validate(['courier' => ['required', Rule::in(array_keys($t->couriers()))]])['courier']);

        return back()->with('ok', __('Saved.'));
    }

    public function store(Request $r)
    {
        $d = self::fields($r);
        DB::transaction(function () use ($d, $r) {
            Team::lockForUpdate()->find($r->user()->team_id);
            if (CourierRule::count() >= CourierRule::MAX) {
                throw ValidationException::withMessages(['courier' => __('Up to :n rules. Remove one you no longer need first.', ['n' => CourierRule::MAX])]);
            }
            CourierRule::create($d + ['rank' => 1 + (int) CourierRule::max('rank')]);
        });

        return back()->with('ok', __('Rule added. It is used when you leave the courier for Orderia to choose.'));
    }

    public function update(Request $r, CourierRule $rule)
    {
        $rule->update($r->boolean('flip') ? ['active' => $r->boolean('active')] : self::fields($r));

        return back()->with('ok', __('Saved.'));
    }

    public function raise(Request $r, CourierRule $rule)
    {
        DB::transaction(function () use ($r, $rule) {
            Team::lockForUpdate()->find($r->user()->team_id);
            $ids = CourierRule::orderBy('rank')->orderBy('id')->pluck('id')->all();
            $i = array_search($rule->id, $ids, true);
            if ($i) {
                [$ids[$i - 1], $ids[$i]] = [$ids[$i], $ids[$i - 1]];
            }
            foreach ($ids as $n => $id) {
                CourierRule::whereKey($id)->update(['rank' => $n + 1]);
            }
        });

        return back();
    }

    public function destroy(CourierRule $rule)
    {
        $rule->delete();

        return back()->with('ok', __('Rule removed.'));
    }

    /** Courier yang akan dipilih untuk order yang sedang diisi. */
    public function quote(Request $r)
    {
        $t = $r->user()->team;
        $qty = array_filter(array_map(fn ($n) => is_scalar($n) ? max(0, min(9999, (int) $n)) : 0, array_slice((array) $r->input('qty'), 0, 1000, true)));
        $text = fn (string $k) => is_string($r->input($k)) ? $r->input($k) : '';
        $x = AutoDesk::courier($t, ['state' => $text('state') ?: null, 'pay' => $text('pay'), 'channel' => $text('channel')] + AutoDesk::goods($t, Product::whereIn('id', array_keys($qty))->with('parts')->get(), $qty));

        return response()->json(['name' => __($t->couriers()[$x['courier']]['name']), 'fee' => $x['fee'], 'why' => $x['why']]);
    }

    /** Saluran manual, marketplace yang disambung, dan yang pernah ditutup. */
    private static function channels(array $skip): array
    {
        $on = MarketShop::open()->distinct()->pluck('market')->all();

        return array_filter(config('orderia.channels'), fn ($c, $k) => $c['manual'] || in_array($k, [...$on, ...$skip], true), ARRAY_FILTER_USE_BOTH);
    }

    private static function fields(Request $r): array
    {
        $manual = array_keys(array_filter(config('orderia.channels'), fn ($c) => $c['manual']));
        $d = $r->validate([
            'courier' => ['required', Rule::in(array_keys($r->user()->team->couriers()))],
            'states' => 'array', 'states.*' => ['string', Rule::in(config('orderia.states'))], 'pays' => 'array', 'pays.*' => ['string', Rule::in(Order::PAY)], 'channels' => 'array', 'channels.*' => ['string', Rule::in($manual)],
            'kg_from' => 'nullable|numeric|min:0|max:1000', 'kg_to' => 'nullable|numeric|min:0.01|max:1000', 'rm_from' => 'nullable|numeric|min:0|max:999999', 'rm_to' => 'nullable|numeric|min:0.01|max:999999',
        ]);
        $n = fn (string $k, int $by) => isset($d[$k]) && (float) $d[$k] > 0 ? (int) round((float) $d[$k] * $by) : null;
        $out = ['courier' => $d['courier'], 'min_grams' => $n('kg_from', 1000), 'max_grams' => $n('kg_to', 1000), 'min_total' => $n('rm_from', 100), 'max_total' => $n('rm_to', 100)];
        foreach (['grams' => 'kg_to', 'total' => 'rm_to'] as $k => $f) {
            if ($out["min_$k"] !== null && $out["max_$k"] !== null && $out["min_$k"] > $out["max_$k"]) {
                throw ValidationException::withMessages([$f => __('"Up to" must be more than "From".')]);
            }
        }
        // Semua ditanda sama dengan tiada syarat.
        foreach (['states' => config('orderia.states'), 'pays' => Order::PAY, 'channels' => $manual] as $k => $all) {
            $v = array_values(array_intersect($all, $d[$k] ?? []));
            $out[$k] = $v && count($v) < count($all) ? $v : null;
        }

        return $out;
    }
}
