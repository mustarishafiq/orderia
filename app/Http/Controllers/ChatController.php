<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatReply;
use App\Models\Listing;
use App\Models\Order;
use App\Support\ChatDesk;
use App\Support\Market\Client;
use App\Support\Market\MarketError;
use App\Support\Photos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Chat pembeli dari semua marketplace dalam satu senarai. */
class ChatController extends Controller
{
    /** Mesej yang ditunjuk sekali gus. */
    private const PAGE = 60;

    public function index(Request $r, ?Chat $chat = null)
    {
        $chat = $chat?->exists ? $chat : null;
        abort_if($chat && ! Chat::shown()->whereKey($chat->id)->exists(), 404);
        $shops = ChatDesk::shops()->orderBy('id')->get();
        // Kedai contoh tiada jadual, jadi pembeli contoh dijawab masa halaman dibuka.
        foreach ($shops->where('demo', true) as $s) {
            rescue(fn () => Cache::add("chat-demo-$s->id", 1, 5) && ChatDesk::pull($s, true), report: false);
        }
        $chat && ChatDesk::seen($chat->refresh());
        $data = $this->list($r, $chat) + $this->talk($r, $chat) + ['shops' => $shops, 'chat' => $chat, 'replies' => ChatReply::orderBy('title')->get()];

        return $r->expectsJson() ? $this->parts($data) : view('chats.index', $data);
    }

    private function list(Request $r, ?Chat $chat): array
    {
        $shop = $r->integer('shop') ?: null;
        $q = Str::limit(trim(is_string($r->input('search')) ? $r->input('search') : ''), 80, '');
        $from = fn () => Chat::shown()->whereNotNull('last_id')->when($shop, fn ($x) => $x->where('market_shop_id', $shop))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereLike('name', "%$q%")->orWhereHas('messages', fn ($m) => $m->where(fn ($t) => $t->whereLike('text', "%$q%")->orWhere('ref', $q)))
                ->orWhereExists(fn ($o) => $o->from('orders')->whereColumn('orders.market_shop_id', 'chats.market_shop_id')->whereColumn('orders.ext_buyer', 'chats.buyer')->where(fn ($t) => $t->where('orders.ext', $q)->orWhere('orders.number', $q)))));
        $wait = $from()->whereNotNull('waiting_at')->count();
        // Bila tiada yang menunggu, terus tunjuk semua.
        $show = in_array($r->input('show'), ['wait', 'all'], true) ? $r->input('show') : ($wait ? 'wait' : 'all');
        $rows = $from()->with(['shop', 'last'])->when($show === 'wait', fn ($x) => $x->whereNotNull('waiting_at')->orderBy('waiting_at')->orderBy('id'), fn ($x) => $x->latest('last_at')->latest('id'))->simplePaginate(40)->withQueryString();
        // Halaman seterusnya sentiasa halaman penuh, bukan jawapan JSON.
        $rows->withPath(route('chats'));

        return ['rows' => $rows, 'show' => $show, 'wait' => $wait, 'search' => $q, 'shop' => $shop, 'keep' => array_filter(['show' => $r->has('show') ? $show : null, 'shop' => $shop, 'search' => $q, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null])];
    }

    private function talk(Request $r, ?Chat $c): array
    {
        if (! $c) {
            return ['talk' => collect(), 'more' => null, 'orders' => collect(), 'cards' => []];
        }
        $n = min(max($r->integer('last'), self::PAGE), 1200);
        $talk = ChatMessage::where('chat_id', $c->id)->with('user')->latest('sent_at')->latest('id')->limit($n + 1)->get();
        $more = $talk->count() > $n ? $n + self::PAGE * 2 : null;
        $talk = $talk->take($n)->reverse()->values();
        $refs = fn (string $k) => $talk->where('kind', $k)->pluck('ref')->filter()->unique()->values();

        return ['talk' => $talk, 'more' => $more, 'orders' => $c->orders(), 'cards' => [
            'order' => Order::where('market_shop_id', $c->market_shop_id)->whereIn('ext', $refs('order'))->get()->keyBy('ext'),
            'product' => Listing::where('market_shop_id', $c->market_shop_id)->whereIn('item_id', $refs('product'))->get()->keyBy('item_id'),
        ]];
    }

    private function parts(array $d)
    {
        return response()->json(['list' => view('chats.senarai', $d)->render(), 'talk' => $d['chat'] ? view('chats.cakap', $d)->render() : null, 'side' => $d['chat'] ? view('chats.pembeli', $d)->render() : null, 'wait' => Chat::waiting()->count(), 'tunggu' => (bool) $d['chat']?->waiting_at])->header('Cache-Control', 'no-store');
    }

    private function answer(Request $r, Chat $c, ?string $ok = null)
    {
        return $r->expectsJson() ? $this->index($r, $c) : redirect()->route('chats.show', [$c] + $r->only(['show', 'shop', 'search']))->with($ok ? ['ok' => $ok] : []);
    }

    public function reply(Request $r, Chat $chat)
    {
        $d = $r->validate(['token' => ['required', 'string', 'max:64'], 'text' => ['required_without_all:photo,order', 'nullable', 'string', 'max:'.ChatDesk::MAX], 'photo' => Photos::RULES, 'order' => ['nullable', 'integer']]);
        if (! $chat->shop->works() || ! $chat->open) {
            return $this->fail($r, __('This chat cannot be answered now.'));
        }
        // Borang yang dihantar semula tak patut simpan gambar kali kedua.
        if (ChatMessage::where('chat_id', $chat->id)->where('token', $d['token'])->exists()) {
            return $this->answer($r, $chat);
        }
        [$kind, $what] = match (true) {
            $r->hasFile('photo') => ['image', Photos::store($r->file('photo'))],
            isset($d['order']) => ['order', Order::where('market_shop_id', $chat->market_shop_id)->findOrFail($d['order'])->ext],
            default => ['text', trim((string) $d['text'])],
        };
        if ($what === '') {
            return $this->fail($r, __('Write a message first.'));
        }
        $m = ChatDesk::reply($chat, $r->user(), $kind, $what, $d['token']);

        return $m->refresh()->status === 'failed' && ! $r->expectsJson() ? $this->fail($r, $m->error) : $this->answer($r, $chat);
    }

    private function fail(Request $r, string $why)
    {
        return $r->expectsJson() ? response()->json(['message' => $why], 422) : back()->withInput()->withErrors(['text' => $why]);
    }

    public function again(Request $r, Chat $chat, ChatMessage $message)
    {
        abort_unless($message->chat_id === $chat->id, 404);
        ChatDesk::again($chat, $message);

        return $this->answer($r, $chat);
    }

    public function done(Request $r, Chat $chat)
    {
        ChatDesk::done($chat, $r->boolean('on'));

        return $this->answer($r, $chat);
    }

    /** Chat dengan pembeli satu order. */
    public function open(Order $order)
    {
        abort_unless($order->shop && Client::ALL[$order->shop->market]::CHAT, 404);
        try {
            return redirect()->route('chats.show', [ChatDesk::open($order), 'show' => 'all']);
        } catch (MarketError $e) {
            return back()->withErrors(['chat' => $e->getMessage()]);
        }
    }

    public function refresh()
    {
        $n = 0;
        $why = [];
        foreach (ChatDesk::shops()->get() as $s) {
            try {
                $n += ChatDesk::pull($s, true);
            } catch (MarketError $e) {
                $why[] = $s->name.': '.$e->getMessage();
            }
        }

        return $why ? back()->withErrors($why) : back()->with('ok', $n ? trans_choice('1 new message.|:n new messages.', $n, ['n' => number_format($n)]) : __('No new messages.'));
    }

    public function save(Request $r, ?ChatReply $reply = null)
    {
        $d = $r->validate(['title' => ['required', 'string', 'max:40'], 'text' => ['required', 'string', 'max:1000']]);
        if ($reply?->exists) {
            $reply->update($d);
        } elseif (ChatReply::count() < 100) {
            ChatReply::create($d);
        }

        return back()->with('ok', __('Quick reply saved.'));
    }

    public function drop(ChatReply $reply)
    {
        $reply->delete();

        return back()->with('ok', __('Quick reply deleted.'));
    }
}
