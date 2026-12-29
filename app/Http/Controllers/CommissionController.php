<?php

namespace App\Http\Controllers;

use App\Models\CommissionPayout;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use App\Support\Commission;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin urus semua penjual. Staf jualan hanya nampak komisen sendiri. */
class CommissionController extends Controller
{
    public function index(Request $r)
    {
        if (! Gate::check('admin')) {
            return redirect()->route('commission.show', Seller::mine($r->user()) ?? abort(404));
        }
        $t = $r->user()->team;
        $n = ['sellers' => Seller::open()->count(), 'payments' => CommissionPayout::count()];
        if ($r->input('tab') === 'payments') {
            return view('commission.payments', ['n' => $n, 'payouts' => CommissionPayout::with('seller.user')->orderByDesc('paid_on')->orderByDesc('id')->paginate(25)->withQueryString()]);
        }
        $m = Commission::month($r->input('month'));
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';
        $all = $this->rows($m);
        $hit = $q === '' ? $all : $all->filter(fn ($s) => str_contains(Str::lower("$s->name $s->phone"), Str::lower($q)))->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $sum = fn ($k) => (int) $all->sum(fn ($s) => $s->f->$k);

        return view('commission.index', ['n' => $n, 'team' => $t, 'm' => $m, 'search' => $q, 'any' => $all->count(), 'staff' => $this->staff(),
            'sum' => ['sales' => $sum('sales'), 'commission' => $sum('commission'), 'waiting' => $sum('waiting'), 'ready' => $sum('ready')],
            'norate' => ! Commission::usual($t)->com_value && $all->contains(fn ($s) => $s->active && ! $s->com_kind),
            'sellers' => new LengthAwarePaginator($hit->forPage($page, 30), $hit->count(), 30, $page, ['path' => route('commission'), 'query' => $r->except('page')])]);
    }

    public function show(Request $r, Seller $seller)
    {
        $this->allow($seller);
        $m = Commission::month($r->input('month'));
        $tab = in_array($r->input('tab'), ['ready', 'waiting'], true) ? $r->input('tab') : 'month';
        $f = Commission::figures($m, $m->copy()->addMonth(), $seller->id)[$seller->id] ?? $this->none();
        $q = match ($tab) {
            'ready' => Commission::ready($seller->id), 'waiting' => Commission::waiting($seller->id), default => $this->monthly($seller, $m)
        };

        return view('commission.show', ['s' => $seller->load('user'), 'team' => $r->user()->team, 'm' => $m, 'tab' => $tab, 'f' => $f, 'staff' => Gate::check('admin') ? $this->staff($seller) : collect(),
            'n' => ['ready' => Commission::ready($seller->id)->count(), 'waiting' => Commission::waiting($seller->id)->count()],
            'orders' => $q->with('returns')->orderByDesc('orders.id')->paginate(30)->withQueryString(), 'payouts' => $seller->payouts()->orderByDesc('paid_on')->orderByDesc('id')->limit(12)->get()]);
    }

    public function store(Request $r)
    {
        $s = Seller::create($this->fields($r));
        if ($r->boolean('login') && ! $s->user_id) {
            return $this->login($r, $s);
        }

        return redirect()->route('commission')->with('ok', __(':n added. Choose them as the seller when you make an order.', ['n' => $s->name]));
    }

    public function update(Request $r, Seller $seller)
    {
        $u = $seller->user?->isAgent() ? $seller->user : null;
        DB::transaction(function () use ($r, $seller, $u) {
            $seller->update(($u ? ['user_id' => $u->id] : []) + $this->fields($r, $seller) + ['active' => $r->boolean('active')]);
            $u && $u->update(['name' => $seller->name]);
        });

        return redirect()->route('commission.show', $seller)->with('ok', __('Saved.'));
    }

    /** Beri ejen login, atau pautan baru kalau dia dah ada. */
    public function login(Request $r, Seller $seller)
    {
        abort_if($seller->isStaff() || ! $seller->active, 404);
        $u = DB::transaction(function () use ($r, $seller) {
            $s = Seller::lockForUpdate()->with('user')->findOrFail($seller->id);
            $u = $s->user ?? User::create(['team_id' => $r->user()->team_id, 'name' => $s->name, 'role' => 'agent', 'locale' => app()->getLocale()]);
            $u->update(['active' => true]);
            $s->update(['user_id' => $u->id]);

            return $u;
        });

        return redirect(route('commission.show', $seller).'#login')->with('invite', ['name' => $seller->name, 'url' => $u->newInvite()]);
    }

    /** Tutup login. Order dan komisennya kekal. */
    public function logout(Seller $seller)
    {
        abort_unless($seller->user?->isAgent(), 404);
        $seller->user->forceFill(['active' => false, 'invite_hash' => null])->save();

        return redirect(route('commission.show', $seller).'#login')->with('ok', __(':n can no longer log in.', ['n' => $seller->name]));
    }

    // ---------- kadar ----------

    public function rates(Request $r)
    {
        return view('commission.rates', ['usual' => Commission::usual($r->user()->team), 'n' => ['sellers' => Seller::open()->count(), 'payments' => CommissionPayout::count()],
            'special' => Product::whereNotNull('com_kind')->orderBy('name')->orderBy('variant')->paginate(50),
            'products' => Product::where('active', true)->whereNull('com_kind')->orderBy('name')->orderBy('variant')->limit(1000)->get(['id', 'name', 'variant', 'sku']),
            'own' => Seller::open()->whereNotNull('com_kind')->with('user')->orderBy('name')->get()]);
    }

    public function saveRate(Request $r)
    {
        Commission::saveUsual($r->user()->team, $this->rate($r));

        return back()->with('ok', __('Saved. New orders use this rate.'));
    }

    public function special(Request $r)
    {
        $p = Product::findOrFail($r->validate(['product' => 'required|integer'], ['product.required' => __('Choose a product.')])['product']);
        $p->update($this->rate($r));

        return back()->with('ok', __('Saved. New orders use this rate.'));
    }

    public function plain(Product $product)
    {
        $product->update(['com_kind' => null, 'com_value' => null]);

        return back()->with('ok', __(':p uses the usual rate again.', ['p' => trim("$product->name $product->variant")]));
    }

    // ---------- bayaran ----------

    public function create(Request $r, Seller $seller)
    {
        $last = $r->input('until') === 'last';
        $orders = Commission::pick($seller, $this->until($last))->with('returns')->get();

        return view('commission.pay', ['s' => $seller->load('user'), 'last' => $last, 'orders' => $orders, 'sum' => (int) $orders->sum(fn ($o) => $o->commissionDue()),
            'full' => $orders->count() === Commission::MAX, 'wait' => Commission::waiting($seller->id)->count()]);
    }

    public function pay(Request $r, Seller $seller)
    {
        $d = $r->validate(['expected' => 'required|integer', 'token' => 'required|string|max:64', 'extra' => ['nullable', 'regex:/^-?\d{1,6}(\.\d{1,2})?$/'], 'extra_note' => 'nullable|string|max:100',
            'paid_on' => 'required|date|before_or_equal:today|after:2020-01-01', 'ref' => 'nullable|string|max:100'], ['extra.regex' => __('Write an amount such as 50, or -20 for a deduction.')]);
        $p = Commission::pay($seller, $this->until($r->input('until') === 'last'), ['expected' => (int) $d['expected'], 'extra' => (int) round((float) ($d['extra'] ?? 0) * 100)] + $d, $r->user());

        return redirect()->route('commission.payment', $p)->with('ok', __('Payment to :n saved.', ['n' => $seller->name]));
    }

    public function payment(CommissionPayout $payout)
    {
        $this->allow($payout->seller);

        return view('commission.payment', ['p' => $payout->load('user', 'seller.user'), 'orders' => $payout->paidOrders()->orderBy('orders.id')->paginate(50)]);
    }

    public function sheet(Request $r, CommissionPayout $payout)
    {
        $this->allow($payout->seller);

        return view('commission.print', ['p' => $payout, 's' => $payout->seller, 'team' => $r->user()->team, 'orders' => $payout->paidOrders()->orderBy('orders.id')->get()]);
    }

    public function undo(CommissionPayout $payout)
    {
        Commission::undo($payout);

        return redirect()->route('commission.show', $payout->seller_id)->with('ok', __('Payment undone. The commission is ready to pay again.'));
    }

    // ---------- Excel ----------

    /** Semua penjual untuk satu bulan. */
    public function summary(Request $r)
    {
        $m = Commission::month($r->input('month'));
        $t = $r->user()->team;
        $rm = fn (int $sen) => number_format($sen / 100, 2, '.', '');

        return $this->csv2('komisen-'.$m->format('Y-m'), [__('Seller'), __('Type'), __('Phone'), __('Rate'), __('Orders'), __('Sales (RM)'), __('Commission (RM)'), __('Waiting (RM)'), __('Ready to pay (RM)'), __('Bank'), __('Account number')],
            // Nombor akaun dipecah empat-empat supaya Excel tak buang sifar atau ringkaskan nombor panjang.
            $this->rows($m)->map(fn ($s) => [$s->name, $s->kindName(), $s->phone ? nomborTelefon($s->phone) : '', $s->rateText($t), $s->f->n, $rm($s->f->sales), $rm($s->f->commission), $rm($s->f->waiting), $rm($s->f->ready), (string) $s->bank, trim(chunk_split((string) $s->account, 4, ' '))]));
    }

    /** Order seorang penjual untuk satu bulan. */
    public function csv(Request $r, Seller $seller)
    {
        $this->allow($seller);
        $m = Commission::month($r->input('month'));
        $rm = fn (int $sen) => number_format($sen / 100, 2, '.', '');

        return $this->csv2('komisen-'.Str::slug($seller->name).'-'.$m->format('Y-m'), [__('Order'), __('Date'), __('Status'), __('Products after discount (RM)'), __('Commission (RM)'), __('Commission paid (RM)'), __('Commission status')],
            $this->monthly($seller, $m)->with('returns')->orderBy('orders.id')->lazy(500)->map(fn ($o) => [$o->number, $o->created_at->format('Y-m-d'), $o->statusName(), $rm($o->subtotal - $o->discount), $rm($o->commissionNow()), $rm($o->commission_paid), Commission::state($o)[0]]));
    }

    private function csv2(string $name, array $head, iterable $rows)
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head, ',', '"', '');
            foreach ($rows as $row) {
                // Excel jalankan sel yang bermula dengan = + - @ sebagai formula.
                fputcsv($out, array_map(fn ($v) => is_string($v) && ! is_numeric($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row), ',', '"', '');
            }
        }, "orderia-$name.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---------- lain ----------

    /** Semua penjual bersama angkanya. Yang dah ditutup hanya nampak kalau masih ada jualan atau baki. */
    private function rows(Carbon $m)
    {
        $f = Commission::figures($m, $m->copy()->addMonth());

        return Seller::with('user')->orderBy('name')->get()->each(fn ($s) => $s->f = $f[$s->id] ?? $this->none())
            ->filter(fn ($s) => $s->active || $s->f->n || $s->f->ready || $s->f->waiting)
            ->sortBy([fn ($a, $b) => $b->f->ready <=> $a->f->ready, fn ($a, $b) => $b->f->sales <=> $a->f->sales])->values();
    }

    private function none(): object
    {
        return (object) ['n' => 0, 'sales' => 0, 'commission' => 0, 'ready' => 0, 'waiting' => 0];
    }

    private function monthly(Seller $s, Carbon $m)
    {
        return $s->orders()->getQuery()->where('orders.created_at', '>=', $m)->where('orders.created_at', '<', $m->copy()->addMonth());
    }

    private function until(bool $last): ?Carbon
    {
        return $last ? today()->startOfMonth() : null;
    }

    private function allow(Seller $s): void
    {
        abort_unless(Gate::check('admin') || $s->user_id === auth()->id(), 404);
    }

    /** Staf yang belum jadi penjual. */
    private function staff(?Seller $s = null)
    {
        return User::ours()->where('active', true)->whereIn('role', ['admin', 'sales'])->whereNotIn('id', Seller::whereNotNull('user_id')->when($s, fn ($q) => $q->whereKeyNot($s->id))->select('user_id'))->orderBy('name')->get();
    }

    private function rate(Request $r, bool $empty = false): array
    {
        $kinds = $empty ? ['usual', 'percent', 'unit'] : ['percent', 'unit'];
        $d = $r->validate(['com_kind' => ['required', Rule::in($kinds)], 'com_value' => ['exclude_if:com_kind,usual', 'required', 'numeric', 'min:0', $r->input('com_kind') === 'percent' ? 'max:100' : 'max:9999']],
            ['com_value.required' => __('Enter the commission rate.'), 'com_value.max' => __('That rate is too high.')]);

        return $d['com_kind'] === 'usual' ? ['com_kind' => null, 'com_value' => null] : ['com_kind' => $d['com_kind'], 'com_value' => (int) round($d['com_value'] * 100)];
    }

    private function fields(Request $r, ?Seller $s = null): array
    {
        $r->merge(['phone' => telefon($r->input('phone')) ?: null, 'account' => preg_replace('/[\s-]/', '', (string) $r->input('account')) ?: null]);
        $d = $r->validate(['user' => ['nullable', 'integer', Rule::in($this->staff($s)->modelKeys())], 'name' => 'required_without:user|nullable|string|max:80', 'phone' => ['nullable', 'regex:/^\d{8,15}$/'],
            'bank' => 'nullable|string|max:60', 'account' => ['nullable', 'regex:/^\d{5,20}$/']], ['name.required_without' => __('Enter the agent\'s name, or choose a staff member.'), 'account.regex' => __('An account number has 5 to 20 digits.')]);
        $u = isset($d['user']) ? User::ours()->staff()->find($d['user']) : null;
        $name = $u?->name ?? Str::squish($d['name']);
        if (Seller::where('name', $name)->when($s, fn ($q) => $q->whereKeyNot($s->id))->exists()) {
            throw ValidationException::withMessages(['name' => __('There is already a seller with this name.')]);
        }

        return ['user_id' => $u?->id, 'name' => $name, 'phone' => $d['phone'] ?? null, 'bank' => $d['bank'] ?? null, 'account' => $d['account'] ?? null] + $this->rate($r, true);
    }
}
