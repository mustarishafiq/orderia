<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Models\InvoiceRequest;
use App\Models\Order;
use App\Support\Invoice\Buyer;
use App\Support\InvoiceAsk;
use App\Support\InvoiceDesk;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvoiceController extends Controller
{
    private const ASKS = 8;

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

        return view('einvoices.index', ['l' => $l, 'f' => $f, 'list' => $list, 'months' => $this->months($l), 'todo' => InvoiceDesk::todo($l), 'loose' => InvoiceDesk::loose($l), 'asks' => InvoiceAsk::queue($l, self::ASKS), 'askn' => InvoiceRequest::pending($l)->count()]);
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
            if (! $i || $b->docs->isNotEmpty() || $b->left['n'] || $b->asked['n'] || $b->done['n']) {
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
        $asked = InvoiceDesk::sum(InvoiceDesk::pending($l, $m, null, true));
        $due = InvoiceDesk::due($m);
        // Warna dan ayat keadaan satu bulan.
        $state = match (true) {
            $m->isCurrentMonth() => [__('Not over yet'), ''],
            $left['n'] > 0 => $due->isPast() ? [__('Late'), 's-out'] : [__('Send by :d', ['d' => tarikh($due)]), 's-low'],
            $asked['n'] > 0 => [__('Requests waiting'), 's-low'],
            $ok->isEmpty() => [__('No sales'), ''],
            $ok->contains(fn ($i) => $i->status !== 'valid') => [__('Being checked by LHDN'), 'o-new'],
            default => [__('Done'), 's-ok'],
        };

        return (object) ['m' => $m, 'key' => $m->format('Y-m'), 'name' => $m->locale(app()->getLocale())->translatedFormat('F Y'), 'docs' => $docs, 'left' => $left, 'asked' => $asked, 'done' => ['n' => (int) $ok->sum('orders'), 'rm' => (int) $ok->sum('total')], 'due' => $due, 'state' => $state];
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
        // Kenal pasti pembeli daripada permintaannya sendiri, invois yang ditolak, rekod pelanggan, kemudian order.
        $req = InvoiceAsk::of($order, $l);
        $req && ! in_array($req->status, InvoiceRequest::PENDING, true) && $req = null;
        $b = Buyer::plain(($req?->data ?? []) + ($old?->data['buyer'] ?? []) + ($order->customer?->tax ?? []) + ['type' => 'person', 'email' => (string) $order->email] + $order->only(['name', 'phone', 'address', 'postcode', 'city', 'state']));

        return view('einvoices.create', ['o' => $order, 'b' => $b, 'old' => $req ? null : $old, 'l' => $l, 'req' => $req]);
    }

    public function store(Request $r, Order $order)
    {
        $i = InvoiceDesk::invoice($order, Buyer::from($r), $r->user());
        $i = InvoiceDesk::push($i);

        return redirect()->route('einvoices.show', $i)->with('ok', $i->status === 'valid' ? __('LHDN accepted this e-Invoice.') : __('e-Invoice created.'));
    }

    /** Setuju dengan semua permintaan pembeli yang menunggu. */
    public function approve()
    {
        $l = InvoiceLink::live() ?? abort(404);
        $n = InvoiceAsk::approve($l);

        return back()->with('ok', $n ? trans_choice(':n request approved. It is sent within a few minutes once its order is paid.|:n requests approved. They are sent within a few minutes once their orders are paid.', $n, ['n' => $n]) : __('No requests are waiting.'));
    }

    public function decline(Request $r, Order $order)
    {
        $l = InvoiceLink::live() ?? abort(404);
        $q = InvoiceAsk::of($order, $l) ?? abort(404);
        $told = InvoiceAsk::decline($q, $r->validate(['reason' => 'required|string|max:200'], ['reason.required' => __('Tell the buyer why.')])['reason']);

        return redirect()->route('orders.show', $order)->with('ok', $told ? __('Request declined. A message with the reason is on its way to the buyer.') : __('Request declined. The buyer sees the reason on the same page.'));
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
