<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Models\Order;
use App\Support\InvoiceDesk;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    public function index(Request $r)
    {
        $l = InvoiceLink::live();
        if (! $l) {
            return view('einvoices.intro');
        }
        $pick = fn (string $k, array $of) => is_string($r->input($k)) && isset($of[$r->input($k)]) ? $r->input($k) : null;
        $f = ['kind' => $pick('kind', Invoice::KINDS), 'status' => $pick('status', Invoice::statusNames()),
            'search' => is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : ''];
        $list = Invoice::now($l)->with('order')->when($f['kind'], fn ($q, $k) => $q->where('kind', $k))->when($f['status'], fn ($q, $k) => $q->where('status', $k))->search($f['search'])->orderByDesc('id')->paginate(25)->withQueryString();

        return view('einvoices.index', ['l' => $l, 'f' => $f, 'list' => $list, 'months' => $this->months($l), 'todo' => InvoiceDesk::todo($l), 'loose' => InvoiceDesk::loose($l)]);
    }

    /** Dua bulan lepas dan bulan ni. */
    private function months(InvoiceLink $l): array
    {
        $out = [];
        for ($i = 0; $i < 3; $i++) {
            $m = today()->startOfMonth()->subMonths($i);
            if ($i && $l->since && $m->copy()->endOfMonth()->lt($l->since)) {
                break;
            }
            $b = $this->brief($l, $m);
            // Bulan lepas yang tiada apa-apa tak perlu ambil tempat.
            if (! $i || $b->docs->isNotEmpty() || $b->left['n'] || $b->done['n']) {
                $out[] = $b;
            }
        }

        return $out;
    }

    private function brief(InvoiceLink $l, Carbon $m): object
    {
        $docs = Invoice::now($l)->where('kind', 'group')->where('month', $m)->orderByDesc('id')->get(['id', 'number', 'status', 'orders', 'total', 'error', 'created_at', 'validated_at', 'team_id', 'mode', 'kind', 'month']);
        $ok = $docs->whereIn('status', Invoice::LIVE);
        $left = InvoiceDesk::sum(InvoiceDesk::pending($l, $m, false));
        $due = InvoiceDesk::due($m);
        // Warna dan ayat keadaan satu bulan.
        $state = match (true) {
            $m->isCurrentMonth() => [__('Not over yet'), ''],
            $left['n'] > 0 => $due->isPast() ? [__('Late'), 's-out'] : [__('Send by :d', ['d' => tarikh($due)]), 's-low'],
            $ok->isEmpty() => [__('No sales'), ''],
            $ok->contains(fn ($i) => $i->status !== 'valid') => [__('Being checked by LHDN'), 'o-new'],
            default => [__('Done'), 's-ok'],
        };

        return (object) ['m' => $m, 'key' => $m->format('Y-m'), 'name' => $m->locale(app()->getLocale())->translatedFormat('F Y'), 'docs' => $docs, 'left' => $left, 'done' => ['n' => (int) $ok->sum('orders'), 'rm' => (int) $ok->sum('total')], 'due' => $due, 'state' => $state];
    }

    public function month(string $month)
    {
        $l = InvoiceLink::live() ?? abort(404);
        $m = $this->parse($month);
        $from = $m->copy();
        $own = Invoice::now($l)->where('kind', 'invoice')->whereIn('status', Invoice::LIVE)->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addMonth())->toBase()->selectRaw('count(*) as n, coalesce(sum(total), 0) as rm')->first();

        return view('einvoices.month', ['l' => $l, 'b' => $this->brief($l, $m), 'own' => ['n' => (int) $own->n, 'rm' => (int) $own->rm], 'mp' => InvoiceDesk::platforms($m), 'big' => InvoiceDesk::pending($l, $m, true)->orderBy('number')->limit(100)->get()]);
    }

    public function storeMonth(Request $r, string $month)
    {
        $made = InvoiceDesk::month($this->parse($month), $r->user());
        if ($made->isEmpty()) {
            return back()->with('ok', __('Every sale in this month already has an e-Invoice.'));
        }
        // Yang pertama dihantar terus. Selebihnya dihantar oleh jadual setiap minit.
        InvoiceDesk::push($made->first());

        return redirect()->route('einvoices.month', $month)->with('ok', $made->count() > 1 ? __(':n e-Invoices created. They are sent within a few minutes.', ['n' => $made->count()]) : __('e-Invoice created and sent.'));
    }

    private function parse(string $month): Carbon
    {
        $m = Carbon::createFromFormat('!Y-m', $month);
        abort_if($m->isFuture() || $m->year < 2024, 404);

        return $m;
    }

    public function create(Order $order)
    {
        $l = InvoiceLink::live();
        if ($no = InvoiceDesk::refuse($order, $l)) {
            throw ValidationException::withMessages(['order' => $no])->redirectTo(route('orders.show', $order));
        }
        $old = Invoice::now($l)->where('order_id', $order->id)->where('kind', 'invoice')->where('status', 'invalid')->latest('id')->first();
        $order->load('customer', 'items');
        // Kenal pasti pembeli daripada invois yang ditolak, kemudian rekod pelanggan, kemudian order.
        $b = ($old?->data['buyer'] ?? []) + ($order->customer?->tax ?? []) + ['type' => 'person', 'email' => (string) $order->email] + $order->only(['name', 'phone', 'address', 'postcode', 'city', 'state']);
        str_starts_with($b['tin'] ?? '', 'EI') && $b['tin'] = '';
        ($b['id_no'] ?? '') === str_repeat('0', 12) && $b['id_no'] = '';
        ($b['sst'] ?? '') === 'NA' && $b['sst'] = '';

        return view('einvoices.create', ['o' => $order, 'b' => $b, 'old' => $old, 'l' => $l]);
    }

    public function store(Request $r, Order $order)
    {
        $clean = fn ($k) => strtoupper(preg_replace('/[\s\-]/', '', is_string($r->input($k)) ? $r->input($k) : ''));
        $r->merge(['phone' => telefon($r->input('phone')), 'tin' => $clean('tin') ?: null, 'id_no' => $clean('id_no') ?: null]);
        $t = $r->input('type');
        $d = $r->validate([
            'type' => ['required', Rule::in(['person', 'company', 'foreign'])], 'name' => 'required|string|max:200',
            'tin' => [$t === 'company' ? 'required' : 'nullable', 'regex:/^(?!EI)[A-Z]{1,2}\d{8,12}$/'],
            'id_no' => [$t === 'person' ? 'required_without:tin' : 'required', 'nullable', $t === 'person' ? 'regex:/^\d{12}$/' : ($t === 'company' ? 'regex:/^\d{12}$/' : 'regex:/^[A-Z0-9]{5,12}$/')],
            'sst' => 'nullable|string|max:35', 'phone' => ['required', 'regex:/^\d{8,15}$/'], 'email' => 'nullable|email:rfc|max:190',
            'address' => 'required|string|max:300', 'postcode' => ['required', 'regex:/^\d{5}$/'], 'city' => 'required|string|max:50', 'state' => ['required', Rule::in(config('orderia.states'))],
        ], [
            'tin.required' => __('A company needs its TIN.'), 'tin.regex' => __('This TIN does not look right. Example: IG12345678901 or C12345678900.'),
            'id_no.required_without' => __('Enter the MyKad number or the TIN.'), 'id_no.required' => $t === 'company' ? __('Enter the registration number.') : __('Enter the passport number.'),
            'id_no.regex' => $t === 'person' ? __('A MyKad number has 12 digits.') : ($t === 'company' ? __('The new registration number has 12 digits.') : __('This passport number does not look right.')),
        ]);
        $i = InvoiceDesk::invoice($order, [
            'type' => $t, 'tin' => $d['tin'] ?? ['person' => 'EI00000000010', 'foreign' => 'EI00000000020'][$t],
            'id_type' => ['person' => 'NRIC', 'company' => 'BRN', 'foreign' => 'PASSPORT'][$t], 'id_no' => $d['id_no'] ?? str_repeat('0', 12),
            'sst' => $t === 'company' && ! empty($d['sst']) ? $d['sst'] : 'NA', 'email' => $d['email'] ?? '',
        ] + array_intersect_key($d, array_flip(['name', 'phone', 'address', 'postcode', 'city', 'state'])), $r->user());
        $i = InvoiceDesk::push($i);

        return redirect()->route('einvoices.show', $i)->with('ok', $i->status === 'valid' ? __('LHDN accepted this e-Invoice.') : __('e-Invoice created.'));
    }

    /** Batalkan atau keluarkan nota untuk order yang duitnya dipulangkan. */
    public function settle(Request $r)
    {
        $l = InvoiceLink::live() ?? abort(404);
        $one = $r->validate(['order' => 'nullable|integer'])['order'] ?? null;
        $n = 0;
        $last = null;
        foreach (InvoiceDesk::loose($l, $one === null ? null : (int) $one) as $x) {
            $last = InvoiceDesk::settle($x, $r->user());
            $n++;
        }
        if ($n === 1 && $last->status === 'waiting') {
            $last = InvoiceDesk::push($last);
        }

        return $n === 1 ? redirect()->route('einvoices.show', $last)->with('ok', $last->status === 'cancelled' ? __('e-Invoice cancelled.') : __('Note created.')) : back()->with('ok', $n ? __(':n notes created. They are sent within a few minutes.', ['n' => $n]) : __('Everything is already in order.'));
    }

    public function show(Invoice $einvoice)
    {
        $l = InvoiceLink::live();
        if ($l && $l->mode === $einvoice->mode && $einvoice->status === 'sent') {
            InvoiceDesk::poll($l, $einvoice);
            $einvoice->refresh();
        }
        $einvoice->load('order', 'parent', 'user', 'ret');

        return view('einvoices.show', ['i' => $einvoice, 'qr' => $this->qr($einvoice), 'notes' => Invoice::where('parent_id', $einvoice->id)->latest('id')->limit(50)->get(), 'text' => $this->text($einvoice)]);
    }

    private function text(Invoice $i): string
    {
        return $i->link() ? __('Hi :name, here is your e-Invoice for order #:n from :shop: :url', ['name' => $i->buyer('name'), 'n' => $i->order?->number, 'shop' => auth()->user()->team->name, 'url' => $i->link()]) : '';
    }

    public function sheet(Invoice $einvoice)
    {
        return view('einvoices.print', ['i' => $einvoice->load('parent', 'order'), 'qr' => $this->qr($einvoice)]);
    }

    public function cancel(Request $r, Invoice $einvoice)
    {
        $why = $r->validate(['reason' => 'required|string|max:300'], ['reason.required' => __('LHDN needs a reason.')])['reason'];
        abort_unless($einvoice->mode === InvoiceLink::live()?->mode, 404);
        InvoiceDesk::cancel($einvoice, $why);

        return back()->with('ok', __('e-Invoice cancelled.'));
    }

    private function qr(Invoice $i): ?string
    {
        return $i->link() ? preg_replace('/^<\?xml[^>]*>\s*/', '', (new Writer(new ImageRenderer(new RendererStyle(180, 0), new SvgImageBackEnd)))->writeString($i->link())) : null;
    }
}
