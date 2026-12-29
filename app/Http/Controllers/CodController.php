<?php

namespace App\Http\Controllers;

use App\Models\CodPayout;
use App\Support\CodDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CodController extends Controller
{
    private const PICK = 'cod.pick';

    public function index(Request $r)
    {
        $tab = in_array($r->input('tab'), ['transit', 'paid'], true) ? $r->input('tab') : 'due';
        $n = ['due' => CodDesk::owed('due')->count(), 'transit' => CodDesk::owed('transit')->count(), 'paid' => CodPayout::count()];
        if ($tab === 'paid') {
            return view('cod.index', ['tab' => $tab, 'n' => $n, 'payouts' => CodPayout::with('user')->orderByDesc('received_on')->orderByDesc('id')->paginate(25)->withQueryString()]);
        }
        $couriers = CodDesk::byCourier($tab);
        // Satu bayaran datang dari satu courier, jadi senarai sentiasa untuk satu courier.
        $c = $couriers->firstWhere('key', $r->input('courier')) ?? $couriers->first();
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';

        return view('cod.index', ['tab' => $tab, 'n' => $n, 'couriers' => $couriers, 'c' => $c, 'search' => $q,
            'orders' => $c ? $this->rows($tab, $c->key, $q)->paginate(50)->withQueryString() : null]);
    }

    /** Simpan pilihan dalam sesi, supaya halaman semakan boleh dimuat semula. */
    public function pick(Request $r)
    {
        $d = $r->validate(['courier' => ['required', Rule::in(array_keys(config('orderia.couriers')))], 'tab' => 'nullable|string', 'list' => 'nullable|string|max:100000',
            'ids' => 'array|max:'.CodDesk::MAX, 'ids.*' => 'integer']);
        $miss = [];
        if ($r->has('list')) {
            [$ids, $miss] = CodDesk::match((string) ($d['list'] ?? ''), $d['courier']);
        } elseif ($r->boolean('all')) {
            $ids = $this->rows($r->input('tab') === 'transit' ? 'transit' : 'due', $d['courier'], Str::limit((string) $r->string('search'), 80, ''))->limit(CodDesk::MAX)->pluck('id')->all();
        } else {
            $r->validate(['ids' => 'required'], ['ids.required' => __('Tick at least one order.')]);
            $ids = array_map('intval', $d['ids']);
        }
        $r->session()->put(self::PICK, ['courier' => $d['courier'], 'ids' => $ids, 'miss' => $miss, 'token' => Str::random(32)]);

        return redirect()->route('cod.create');
    }

    public function create(Request $r)
    {
        if (! $p = $r->session()->get(self::PICK)) {
            return redirect()->route('cod');
        }
        $q = CodDesk::owed()->where('courier', $p['courier'])->whereIn('id', $p['ids']);

        return view('cod.create', ['p' => $p, 'c' => config("orderia.couriers.{$p['courier']}"), 'n' => (clone $q)->count(), 'sum' => (int) (clone $q)->sum('total'),
            'moving' => (clone $q)->where('status', 'shipped')->count(), 'orders' => $q->orderBy('id')->limit(100)->get()]);
    }

    public function store(Request $r)
    {
        if (! $p = $r->session()->get(self::PICK)) {
            return redirect()->route('cod');
        }
        $d = $r->validate(['expected' => 'required|integer', 'received' => 'required|numeric|min:0.01|max:99999999', 'received_on' => 'required|date|before_or_equal:today|after:2020-01-01', 'ref' => 'nullable|string|max:100']);
        $x = CodDesk::pay($p['courier'], $p['ids'], ['received' => sen($d['received']), 'expected' => (int) $d['expected'], 'token' => $p['token']] + $d, $r->user());
        $r->session()->forget(self::PICK);

        return redirect()->route('cod.show', $x)->with('ok', __('Payment saved. :n COD orders are now paid.', ['n' => number_format($x->orders)]));
    }

    public function show(CodPayout $payout)
    {
        return view('cod.show', ['p' => $payout->load('user'), 'orders' => $payout->paidOrders()->orderBy('id')->paginate(50)]);
    }

    public function undo(Request $r, CodPayout $payout)
    {
        CodDesk::undo($payout, $r->user());

        return redirect()->route('cod', ['courier' => $payout->courier])->with('ok', __('Payment undone. The orders are waiting for COD money again.'));
    }

    private function rows(string $tab, string $courier, string $q)
    {
        return CodDesk::owed($tab)->where('courier', $courier)->filter(['search' => $q])->orderBy($tab === 'due' ? 'done_at' : 'shipped_at')->orderBy('id');
    }
}
