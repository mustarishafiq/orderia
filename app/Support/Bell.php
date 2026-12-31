<?php

namespace App\Support;

use App\Models\Basket;
use App\Models\Chat;
use App\Models\CourierLink;
use App\Models\GatewayLink;
use App\Models\Hook;
use App\Models\InvoiceLink;
use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Message;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Review;
use App\Models\Shopfront;
use App\Models\User;
use App\Models\Wait;
use App\Models\WhatsAppLink;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Loceng notis. Dikira terus daripada data kedai dan dikumpul ikut jenis, jadi seribu
 * order baru tetap satu baris, dan notis hilang sendiri bila perkaranya selesai.
 *
 * Yang disimpan hanya apa yang setiap orang dah lihat: bilangan (n) dan tanda terakhir (m).
 */
final class Bell
{
    public const GROUPS = ['order', 'stock', 'money', 'link'];

    /** Angka yang menu di tepi juga guna. @var array<string,mixed> */
    public readonly array $nums;

    private ?Collection $rows = null;

    /** @param array<string,int>|null $since tanda terakhir yang dah dihantar, bila dikira untuk telefon dan email */
    private function __construct(private readonly User $me, private readonly ?array $since = null)
    {
        [$sales, $admin, $stock] = [$this->can('sales'), $this->can('admin'), $this->can('stock')];
        $l = $sales ? InvoiceLink::live() : null;
        $this->nums = [
            'orders' => Dashboard::counts(),
            'returns' => Dashboard::returns()['todo'],
            'cod' => $sales ? CodDesk::late()->count() : 0,
            'loose' => $admin ? Listing::shown()->whereNull('product_id')->count() : 0,
            'unsent' => $sales ? self::unsent()->count() : 0,
            'chats' => $sales && ChatDesk::any() ? Chat::waiting()->count() : null,
            'invoice' => $l ? InvoiceDesk::todo($l) : null,
            'stuck' => $sales && (GatewayLink::mine() || Payment::exists()) ? Payment::stuck()->count() : null,
            'reviews' => $sales && ($f = Shopfront::mine()) ? Review::waiting()->count() : null,
            'baskets' => $sales && ($f?->baskets || ($f && Basket::left()->exists())) ? Basket::waiting()->count() : null,
            // Menu ni keluar hanya bila ada pembeli yang meminta.
            'waits' => $sales && ($f ?? null) && Wait::exists() ? (($p = WaitDesk::ready()) ? Wait::waiting()->whereIn('product_id', $p)->count() : 0) : null,
            'purchases' => $stock ? Purchase::late()->count() : 0,
        ];
    }

    /** Sekali sahaja untuk setiap permintaan. */
    public static function of(Request $r): self
    {
        $r->attributes->has('bell') || $r->attributes->set('bell', new self($r->user()));

        return $r->attributes->get('bell');
    }

    /** Untuk dihantar keluar, tanpa menyentuh apa yang orang tu dah lihat. @param array<string,int> $since */
    public static function away(User $u, array $since): self
    {
        return new self($u, $since);
    }

    private function can(string $what): bool
    {
        return Gate::forUser($this->me)->check($what);
    }

    /** @param array{int,int}|null $s */
    public static function isNew(array $x, ?array $s): bool
    {
        return ! $s || $x['n'] > $s[0] || ($x['swap'] ? $x['n'] === $s[0] && $x['m'] !== $s[1] : $x['m'] > $s[1]);
    }

    /** Bila ada yang selesai, kira semula dari situ supaya yang baru lepas ni tetap dikesan. @return array{int,int} */
    public static function settle(array $x, array $s): array
    {
        return [min($s[0], $x['n']), $x['swap'] && $x['n'] < $s[0] ? $x['m'] : $s[1]];
    }

    public static function groupName(string $g): string
    {
        return ['order' => __('Orders'), 'stock' => __('Stock'), 'money' => __('Money'), 'link' => __('Connections')][$g];
    }

    /** Kumpulan yang orang ni boleh terima. @return list<string> */
    public static function groups(User $u): array
    {
        return array_values(array_filter(self::GROUPS, fn ($g) => Gate::forUser($u)->check(['order' => 'staff', 'stock' => 'stock', 'money' => 'sales', 'link' => 'admin'][$g])));
    }

    public function unread(): int
    {
        return $this->rows()->where('new', true)->count();
    }

    /** Untuk disimpan sebagai dah dilihat bila loceng dibuka. */
    public function marks(): string
    {
        return json_encode($this->rows()->mapWithKeys(fn ($x) => [$x['key'] => [$x['n'], $x['m']]])->all() ?: (object) []);
    }

    /** @return Collection<int,array<string,mixed>> */
    public function rows(): Collection
    {
        return $this->rows ??= $this->build();
    }

    /** @param array<string,array{int,int}> $marks */
    public static function see(User $u, array $marks): void
    {
        self::keep($u, ['seen' => $marks] + ($u->bell ?? []));
    }

    /** @param list<string> $on */
    public static function choose(User $u, array $on): void
    {
        self::keep($u, ['off' => array_values(array_diff(self::groups($u), $on))] + ($u->bell ?? []));
    }

    public static function sending(User $u, array $prefs): void
    {
        self::keep($u, ['send' => $prefs] + ($u->bell ?? []));
    }

    /** Beberapa tajuk pertama dalam satu ayat. */
    public static function brief(Collection $t, int $max = 3): string
    {
        return $t->take($max)->implode(', ').($t->count() > $max ? ' '.__('and :n more', ['n' => number_format($t->count() - $max)]) : '');
    }

    private static function keep(User $u, array $bell): void
    {
        $u->timestamps = false;
        $u->forceFill(['bell' => $bell])->saveQuietly();
        $u->timestamps = true;
    }

    private static function unsent()
    {
        return Message::where('status', 'failed')->where('created_at', '>=', now()->subDays(2));
    }

    private function build(): Collection
    {
        $on = array_diff(self::groups($this->me), $this->me->bell['off'] ?? []);
        $rows = collect();
        foreach ($on as $g) {
            $rows = $rows->concat(array_map(fn ($x) => $x + ['group' => $g, 'label' => self::label($x['key']), 'count' => number_format($x['n'])], $this->{$g}()));
        }
        $seen = $this->me->bell['seen'] ?? [];
        $now = [];
        $rows = $rows->map(function ($x) use ($seen, &$now) {
            $s = $seen[$x['key']] ?? null;
            $x['new'] = self::isNew($x, $s);
            $s && $now[$x['key']] = self::settle($x, $s);

            return $x;
        });
        // Jenis yang ditutup atau dah selesai dibuang terus.
        $this->since !== null || $now === $seen || self::see($this->me, $now);

        return $rows->sortBy(fn ($x) => [$x['past'], ! $x['new'], $x['past'] ? -$x['at']->timestamp : ['me' => 0, 'ku' => 1][$x['tone']]])->values();
    }

    /** Nama pendek dalam senarai loceng. Bilangannya ditunjuk berasingan. */
    private static function label(string $k): string
    {
        return ['hold.cancel' => __('Buyer wants to cancel'), 'hold.stock' => __('Not enough stock'), 'hold.address' => __('Incomplete address'), 'hold.unpaid' => __('Payment not confirmed'), 'hold.link' => __('Product not matched'), 'hold.store' => __('Does not match Shopify'),
            'chat' => __('Buyer chats to answer'), 'chat.late' => __('Buyer chats waiting too long'), 'chat.given' => __('Chats given to you'), 'message' => __('Messages not sent'), 'returns' => __('Returns to finish'), 'review' => __('Reviews to check'), 'basket' => __('Unfinished carts'), 'wait' => __('Back in stock, tell buyers'), 'stock.out' => __('Out of stock'), 'stock.low' => __('Low stock'), 'purchase' => __('Late purchases'),
            'pay.stuck' => __('Online payments to check'), 'cod' => __('Late COD money'), 'invoice.ask' => __('e-Invoice requests'), 'invoice.bad' => __('Rejected e-Invoices'), 'pay.in' => __('Paid online'), 'loose' => __('Marketplace products not matched')][$k] ?? '';
    }

    private static function row(string $key, string $tone, string $icon, string $title, ?string $text, string $url, int $n, int $m = 0, ?Carbon $at = null, bool $past = false, bool $swap = false, ?array $mark = null): array
    {
        return compact('key', 'tone', 'icon', 'title', 'text', 'url', 'n', 'm', 'at', 'past', 'swap', 'mark');
    }

    private static function c(string $s, int $n): string
    {
        return trans_choice($s, $n, ['n' => number_format($n)]);
    }

    private function order(): array
    {
        $b = $this->nums['orders'];
        $sales = $this->can('sales');
        $say = [
            'cancel' => ['me', 'silang', __('1 buyer wants to cancel|:n buyers want to cancel'), $sales],
            'store' => ['me', 'semula', __('1 order does not match Shopify|:n orders do not match Shopify'), $sales],
            'stock' => ['me', 'stok', __('1 order without enough stock|:n orders without enough stock'), true],
            'address' => ['ku', 'pin', __('1 order with an incomplete address|:n orders with an incomplete address'), $sales],
            'unpaid' => ['ku', 'bank', __('1 payment to confirm|:n payments to confirm'), $sales],
            'link' => ['ku', 'sambung', __('1 order with an unmatched product|:n orders with an unmatched product'), $this->can('admin')],
        ];
        $say = array_filter($say, fn ($x, $k) => $x[3] && $b[$k], ARRAY_FILTER_USE_BOTH);
        $last = $say ? Order::where('status', 'new')->whereIn('hold', array_keys($say))->toBase()->selectRaw('hold, max(id) as id')->groupBy('hold')->pluck('id', 'hold')->all() : [];
        isset($say['store']) && $last['store'] = Order::stuck()->max('id');
        isset($say['cancel']) && $last['cancel'] = Order::asking()->max('id');
        $who = $last ? Order::whereIn('id', $last)->get(['id', 'number', 'name'])->keyBy('id') : collect();
        $out = [];
        foreach ($say as $k => [$tone, $icon, $t]) {
            $o = $who[$last[$k] ?? 0] ?? null;
            $out[] = self::row("hold.$k", $tone, $icon, self::c($t, $b[$k]), $o ? __('Latest: #:n, :who', ['n' => $o->number, 'who' => $o->name]) : null, route('orders', ['tab' => 'hold', 'hold' => $k]), $b[$k], (int) $o?->id);
        }
        if ($n = $this->nums['chats']) {
            // Bila ada yang dah lama menunggu, itu yang disebut dulu.
            $late = Chat::waiting()->where('waiting_at', '<', Hours::of($this->me->team)->ago(Chat::LATE))->count();
            $new = Carbon::parse(Chat::waiting()->max('waiting_at'))->timestamp;
            $out[] = $late ? self::row('chat.late', 'me', 'chat', self::c(__('1 buyer has waited over :h hours for an answer|:n buyers have waited over :h hours for an answer', ['h' => Chat::LATE]), $late), __('Slow answers lower shop ratings, and WhatsApp closes after 24 hours'), route('chats'), $late)
                : self::row('chat', 'ku', 'chat', self::c(__('1 buyer chat to answer|:n buyer chats to answer'), $n), null, route('chats'), $n, $new);
        }
        if ($this->nums['chats'] !== null && $n = ($mine = fn () => Chat::shown()->where('user_id', $this->me->id)->whereNotNull('given_at'))()->count()) {
            $out[] = self::row('chat.given', 'ku', 'orang', self::c(__('1 chat was given to you|:n chats were given to you'), $n), null, route('chats', ['show' => 'mine']), $n, Carbon::parse($mine()->max('given_at'))->timestamp);
        }
        if ($n = $this->nums['unsent']) {
            $out[] = self::row('message', 'ku', 'hantar', self::c(__('1 message was not sent|:n messages were not sent'), $n), __('The buyer has not been told yet'), route('messages'), $n, (int) self::unsent()->max('id'));
        }
        if ($n = $this->nums['returns']) {
            $out[] = self::row('returns', 'ku', 'pulang', self::c(__('1 return to finish|:n returns to finish'), $n), null, route('returns'), $n);
        }
        if ($n = $this->nums['baskets']) {
            $out[] = self::row('basket', 'ku', 'jam', self::c(__('1 buyer left a cart|:n buyers left a cart'), $n), __('Remind them on WhatsApp'), route('baskets'), $n, Carbon::parse(Basket::waiting()->max('seen_at'))->timestamp);
        }
        if ($n = $this->nums['waits']) {
            $out[] = self::row('wait', 'ku', 'loceng', self::c(__('1 buyer is waiting for something back in stock|:n buyers are waiting for something back in stock'), $n), __('Tell them on WhatsApp'), route('waits'), $n, crc32(implode(',', WaitDesk::ready())));
        }
        if ($n = $this->nums['reviews']) {
            $out[] = self::row('review', 'ku', 'bintang', self::c(__('1 review to check|:n reviews to check'), $n), __('Buyers do not see them until you show them'), route('reviews', ['tab' => 'wait']), $n, Carbon::parse(Review::waiting()->max('sent_at'))->timestamp);
        }

        return [...$out, ...$this->fresh()];
    }

    /** Order yang masuk tanpa ditaip oleh staf dalam 24 jam lepas, satu baris untuk setiap tempat. */
    private function fresh(): array
    {
        $agents = User::ours()->where('role', 'agent')->pluck('id');
        $day = fn () => Order::where('created_at', '>=', now()->subDay());
        $sum = 'count(*) as n, max(id) as m, max(created_at) as t';
        $after = fn ($q, string $k) => $this->since === null ? $q : $q->where('id', '>', $this->since[$k] ?? 0);
        $all = $day()->whereNotNull('market_shop_id');
        $this->since === null || $all->where(function ($q) {
            foreach (array_filter(config('orderia.channels'), fn ($c) => ! $c['manual']) as $k => $_) {
                $q->orWhere(fn ($w) => $w->where('channel', $k)->where('id', '>', $this->since["in.$k"] ?? 0));
            }
        });
        $rows = $all->toBase()->selectRaw("channel, $sum")->groupBy('channel')->get();
        $out = $rows->map(function ($x) {
            $c = config("orderia.channels.$x->channel");

            return self::row("in.$x->channel", 'hi', 'kedai', self::c(__('1 new order from :c|:n new orders from :c'), (int) $x->n), null, route('orders', ['tab' => 'all', 'channel' => $x->channel]), (int) $x->n, (int) $x->m, Carbon::parse($x->t), true, mark: $c) + ['c' => __($c['name'])];
        })->all();
        foreach ([['shop', 'beg', __('Online shop'), $day()->where('from_shop', true)], ['api', 'sambung', __('Your website (API)'), $day()->whereNotNull('api_key_id')], ['agent', 'komisen', __('Agents'), $day()->whereIn('user_id', $agents)]] as [$k, $i, $name, $q]) {
            $x = $after($q, "in.$k")->toBase()->selectRaw($sum)->first();
            $x->n && $out[] = self::row("in.$k", 'hi', $i, self::c(__('1 new order from :c|:n new orders from :c'), (int) $x->n), null, route('orders', ['tab' => 'all'] + ($k === 'shop' ? ['channel' => 'website'] : [])), (int) $x->n, (int) $x->m, Carbon::parse($x->t), true) + ['c' => $name];
        }

        return array_map(fn ($x) => ['title' => str_replace(':c', $x['c'], $x['title']), 'label' => $x['c'], 'count' => trans_choice('1 order|:n orders', $x['n'], ['n' => number_format($x['n'])])] + $x, $out);
    }

    private function stock(): array
    {
        $out = [];
        $live = Product::physical()->where('active', true);
        foreach ([['out', 'me', 'kotak', __('1 product is out of stock|:n products are out of stock'), (clone $live)->whereColumn('on_hand', '<=', 'reserved')], ['low', 'ku', 'stok', __('1 product is running low|:n products are running low'), (clone $live)->whereColumn('on_hand', '>', 'reserved')->whereRaw('on_hand <= reserved + low_at')]] as [$k, $tone, $icon, $t, $q]) {
            $p = $q->orderBy('id')->pluck('name', 'id');
            $n = $p->count();
            $two = $p->unique()->take(2);
            $n && $out[] = self::row("stock.$k", $tone, $icon, self::c($t, $n), $two->implode(', ').($n > $two->count() ? ' '.__('and :n more', ['n' => number_format($n - $two->count())]) : ''), route('stock', ['tab' => $k]), $n, crc32($p->keys()->implode(',')), swap: true);
        }
        if ($n = $this->nums['purchases']) {
            $out[] = self::row('purchase', 'ku', 'troli', self::c(__('1 purchase has not arrived|:n purchases have not arrived'), $n), __('Past the date the supplier gave'), route('purchases'), $n);
        }

        return $out;
    }

    private function money(): array
    {
        $out = [];
        if ($n = $this->nums['stuck']) {
            $out[] = self::row('pay.stuck', 'me', 'kad', self::c(__('1 online payment needs a look|:n online payments need a look'), $n), __('The money came in but does not fit the order'), route('payments', ['tab' => 'stuck']), $n, (int) Payment::stuck()->max('id'));
        }
        if ($n = $this->nums['cod']) {
            $out[] = self::row('cod', 'ku', 'duit', self::c(__('COD money is late for 1 order|COD money is late for :n orders'), $n), __(':rm not paid by the courier yet', ['rm' => rm((int) CodDesk::late()->sum('total'))]), route('cod'), $n);
        }
        $i = $this->nums['invoice'];
        if ($n = $i['asked'] ?? 0) {
            $out[] = self::row('invoice.ask', 'ku', 'invois', self::c(__('1 buyer asks for an e-Invoice|:n buyers ask for an e-Invoice'), $n), null, route('einvoices'), $n);
        }
        if ($n = $i['invalid'] ?? 0) {
            $out[] = self::row('invoice.bad', 'me', 'invois', self::c(__('1 e-Invoice was rejected|:n e-Invoices were rejected'), $n), __('Correct it and send it again'), route('einvoices'), $n);
        }
        $from = now()->subDay();
        $last = $this->since['pay.in'] ?? 0;
        $x = Payment::where('status', 'paid')->where('paid_at', '>=', $last > $from->timestamp ? Carbon::createFromTimestamp($last + 1, config('app.timezone')) : $from)->whereNull('problem')->toBase()->selectRaw('count(*) as n, sum(amount) as rm, max(paid_at) as t, max(id) as m')->first();
        if ($x->n) {
            $t = Carbon::parse($x->t);
            $out[] = self::row('pay.in', 'hi', 'duit', __(':rm paid online', ['rm' => rm((int) $x->rm)]), self::c(__('1 payment|:n payments'), (int) $x->n), route('payments'), (int) $x->n, $t->timestamp, $t, true) + ['count' => rm((int) $x->rm)];
        }

        return $out;
    }

    private function link(): array
    {
        $out = [];
        $cut = fn (string $k, string $icon, string $name, string $text, string $url, Carbon $at, ?array $mark = null) => self::row("cut.$k", 'me', $icon, __(':n is disconnected', ['n' => $name]), $text, $url, 1, $at->timestamp, mark: $mark) + ['label' => $name, 'count' => __('Disconnected')];
        foreach (MarketShop::open()->orderBy('id')->get() as $s) {
            $c = config("orderia.channels.$s->market");
            if ($s->broken_at) {
                $out[] = $cut("shop.$s->id", 'kedai', $s->name, __('Orders from :c stopped coming in on :d', ['c' => $c['name'], 'd' => bila($s->broken_at)]), route('market'), $s->broken_at, $c);
            } elseif ($s->ending()) {
                $out[] = self::row("soon.shop.$s->id", 'ku', 'jam', __('Log in to :n again soon', ['n' => $s->name]), __('The connection ends on :d', ['d' => tarikh($s->relogin_at)]), route('market'), 1, $s->relogin_at->timestamp, mark: $c) + ['label' => $s->name, 'count' => __('Ending soon')];
            }
        }
        foreach ([[CourierLink::first(), 'courier', 'lori', 'EasyParcel', __('Couriers cannot be booked until it is connected again'), 'courier'],
            [WhatsAppLink::first(), 'wa', 'wa', 'WhatsApp', __('Buyers get no WhatsApp messages until it is connected again'), 'notices'],
            [$g = GatewayLink::mine(), 'pay', 'kad', $g?->name() ?? '', __('Buyers cannot pay online until it is connected again'), 'gateway'],
            [InvoiceLink::live(), 'invoice', 'invois', 'MyInvois', __('e-Invoices are not sent until it is connected again'), 'einvoice.link']] as [$l, $k, $icon, $name, $text, $to]) {
            $l?->broken_at && $out[] = $cut($k, $icon, $name, $text, route($to), Carbon::parse($l->broken_at));
        }
        foreach (Hook::whereNotNull('broken_at')->orderBy('id')->get() as $h) {
            $out[] = $cut("hook.$h->id", 'sambung', $h->host(), __('It did not answer, so it no longer hears about orders'), route('developer'), $h->broken_at);
        }
        if ($this->me->operator && ($x = BackupDesk::trouble())) {
            [$why, $b] = $x;
            $out[] = self::row('backup', 'me', 'kotak', ['failed' => __('The last backup failed'), 'late' => __('No new backup in over a day'), 'copy' => __('The copy outside this server failed')][$why], __('If the server breaks now, new data is lost'), route('owner.backups'), 1, (int) $b?->id) + ['label' => __('System backup'), 'count' => $why === 'late' ? __('Late') : __('Failed')];
        }
        if ($n = $this->nums['loose']) {
            $out[] = self::row('loose', 'ku', 'sambung', self::c(__('1 marketplace product is not matched|:n marketplace products are not matched'), $n), __('Stock is not sent for it yet'), route('market'), $n, (int) Listing::shown()->whereNull('product_id')->max('id'));
        }

        return $out;
    }
}
