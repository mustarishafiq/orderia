<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatReply;
use App\Models\Listing;
use App\Models\Order;
use App\Models\User;
use App\Models\WhatsAppLink;
use App\Support\Away;
use App\Support\BuyerDesk;
use App\Support\ChatDesk;
use App\Support\ChatShare;
use App\Support\Hours;
use App\Support\Market\Client;
use App\Support\Market\MarketError;
use App\Support\Message\WaChat;
use App\Support\Photos;
use App\Support\WaDemo;
use App\Support\WaDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Chat pembeli dari semua marketplace dan WhatsApp dalam satu senarai. */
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
        $wa = WhatsAppLink::first();
        $wa?->demo && rescue(fn () => Cache::add("chat-demo-wa-$wa->id", 1, 5) && WaDemo::run($wa));
        ($wa?->demo || $shops->contains('demo', true)) && rescue(fn () => Away::run($r->user()->team, true));
        $chat && ChatDesk::seen($chat->refresh());
        $staff = ChatShare::staff();
        $here = $chat ? ChatShare::here($chat, $r->user(), $staff) : collect();
        $chat?->given_at && $chat->user_id === $r->user()->id && $chat->update(['given_at' => null]);
        $data = $this->list($r, $staff) + ['jam' => Hours::of($r->user()->team), 'staff' => $staff, 'here' => $here, 'names' => $chat ? User::ours()->pluck('name', 'id') : collect()] + $this->talk($r, $chat) + ['shops' => $shops, 'wa' => $wa, 'chat' => $chat, 'replies' => ChatReply::orderBy('title')->get()];

        return $r->expectsJson() ? $this->parts($data) : view('chats.index', $data);
    }

    private function list(Request $r, Collection $staff): array
    {
        // Selain diri sendiri, boleh juga tengok chat staf lain dan yang tiada pemegang.
        $who = $r->input('who') === 'none' ? 'none' : ($staff->has($r->integer('who')) ? $r->integer('who') : $r->user()->id);
        $shop = $r->input('shop') === 'wa' ? 'wa' : ($r->integer('shop') ?: null);
        $q = Str::limit(trim(is_string($r->input('search')) ? $r->input('search') : ''), 80, '');
        $tel = telefon($q);
        $from = fn () => Chat::shown()->whereNotNull('last_id')->when($shop, fn ($x) => $shop === 'wa' ? $x->whereNotNull('chats.wa') : $x->where('market_shop_id', $shop))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereLike('name', "%$q%")->orWhereHas('messages', fn ($m) => $m->where(fn ($t) => $t->whereLike('text', "%$q%")->orWhere('ref', $q)))
                ->orWhereExists(fn ($o) => $o->from('orders')->whereColumn('orders.market_shop_id', 'chats.market_shop_id')->whereColumn('orders.ext_buyer', 'chats.buyer')->where(fn ($t) => $t->where('orders.ext', $q)->orWhere('orders.number', $q)))
                ->orWhereExists(fn ($o) => $o->from('orders')->whereColumn('orders.team_id', 'chats.team_id')->whereNotNull('chats.phone')->whereColumn('orders.phone', 'chats.phone')->where('orders.number', ltrim($q, '#')))
                ->when(strlen($tel) > 5, fn ($x) => $x->orWhereLike('phone', "%$tel%"))));
        $wait = $from()->whereNotNull('waiting_at')->count();
        $held = fn () => $from()->where('user_id', $who === 'none' ? null : $who);
        // Bila tiada yang menunggu, terus tunjuk semua.
        $show = in_array($r->input('show'), ['wait', 'mine', 'all'], true) ? $r->input('show') : ($wait ? 'wait' : 'all');
        $rows = match ($show) {
            'wait' => $from()->whereNotNull('waiting_at')->orderBy('waiting_at')->orderBy('id'),
            // Yang perlu dijawab dulu, kemudian yang dah selesai.
            'mine' => $held()->orderByRaw('waiting_at is null')->orderBy('waiting_at')->latest('last_at')->latest('id'),
            default => $from()->latest('last_at')->latest('id'),
        };
        $rows = $rows->with(['shop', 'link', 'last', 'user'])->simplePaginate(40)->withQueryString();
        // Halaman seterusnya sentiasa halaman penuh, bukan jawapan JSON.
        $rows->withPath(route('chats'));

        return ['rows' => $rows, 'show' => $show, 'wait' => $wait, 'who' => $who, 'held' => $held()->whereNotNull('waiting_at')->count(), 'search' => $q, 'shop' => $shop, 'keep' => array_filter(['show' => $r->has('show') ? $show : null, 'who' => $r->has('who') ? $who : null, 'shop' => $shop, 'search' => $q, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null])];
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
        // Berita order duduk di tempatnya dalam perbualan, tapi tak dikira sebagai jawapan.
        $c->byWa() && $talk = $talk->concat(WaDesk::told($c, $more ? $talk[0]->sent_at : now()->subDays(90)))->sortBy(fn ($m) => $m->sent_at->timestamp)->values();
        $refs = fn (string $k) => $talk->where('kind', $k)->pluck('ref')->filter()->unique()->values();

        return ['talk' => $talk, 'more' => $more, 'orders' => $c->orders(), 'cards' => [
            'order' => Order::where('market_shop_id', $c->market_shop_id ?? 0)->whereIn('ext', $refs('order'))->get()->keyBy('ext'),
            'product' => Listing::where('market_shop_id', $c->market_shop_id ?? 0)->whereIn('item_id', $refs('product'))->get()->keyBy('item_id'),
        ]];
    }

    private function parts(array $d)
    {
        return response()->json(['list' => view('chats.senarai', $d)->render(), 'talk' => $d['chat'] ? view('chats.cakap', $d)->render() : null, 'side' => $d['chat'] ? view('chats.pembeli', $d)->render() : null, 'hold' => $d['chat'] ? view('chats.pegang', $d)->render() : null, 'wait' => Chat::waiting()->count(), 'tunggu' => (bool) $d['chat']?->waiting_at, 'boleh' => $d['chat']?->state()])->header('Cache-Control', 'no-store');
    }

    private function answer(Request $r, Chat $c, ?string $ok = null)
    {
        return $r->expectsJson() ? $this->index($r, $c) : redirect()->route('chats.show', [$c] + $r->only(['show', 'who', 'shop', 'search']))->with($ok ? ['ok' => $ok] : []);
    }

    public function reply(Request $r, Chat $chat)
    {
        $d = $r->validate(['token' => ['required', 'string', 'max:64'], 'text' => ['required_without_all:photo,order,ask', 'nullable', 'string', 'max:'.ChatDesk::MAX], 'photo' => Photos::RULES, 'order' => ['nullable', 'integer'], 'ask' => ['nullable', 'in:reply,phone']]);
        $nudge = $chat->byWa() && ($d['ask'] ?? null) === 'reply';
        if ($nudge ? ! $chat->works() : ! $chat->can()) {
            return $this->fail($r, $chat->byWa() && $chat->works() ? __('WhatsApp only allows answers within 24 hours after the buyer writes.') : __('This chat cannot be answered now.'));
        }
        // Borang yang dihantar semula tak patut simpan gambar kali kedua.
        if (ChatMessage::where('chat_id', $chat->id)->where('token', $d['token'])->exists()) {
            return $this->answer($r, $chat);
        }
        if ($nudge) {
            $why = WaDesk::stopped($chat) ? __('The buyer has stopped receiving messages.') : (! $chat->link->approved('ask', BuyerDesk::prefs($r->user()->team)['lang']) ? __('Meta has not approved this message yet.') : null);
            if ($why) {
                return $this->fail($r, $why);
            }
            $m = WaDesk::nudge($chat, $r->user(), $d['token']);

            return $m->refresh()->status === 'failed' && ! $r->expectsJson() ? $this->fail($r, $m->error) : $this->answer($r, $chat);
        }
        [$kind, $what] = match (true) {
            $chat->byWa() && isset($d['ask']) => ['phone', __('Can you share your phone number? We need it for the order and the courier.', [], BuyerDesk::prefs($r->user()->team)['lang'])],
            $r->hasFile('photo') => ['image', Photos::store($r->file('photo'))],
            isset($d['order']) && ! $chat->byWa() => ['order', Order::where('market_shop_id', $chat->market_shop_id)->findOrFail($d['order'])->ext],
            default => ['text', trim((string) ($d['text'] ?? ''))],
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
        ChatDesk::done($chat, $r->boolean('on'), $r->user());

        return $this->answer($r, $chat);
    }

    /** Beri chat kepada staf lain, ambil sendiri, atau lepaskan. */
    public function hold(Request $r, Chat $chat)
    {
        $d = $r->validate(['user' => ['nullable', 'integer', Rule::in(ChatShare::staff()->keys())]]);
        ChatShare::give($chat, isset($d['user']) ? ChatShare::staff()[$d['user']] : null, $r->user());

        return $this->answer($r, $chat);
    }

    /** Nota untuk staf sahaja. Ia tak pernah dihantar kepada pembeli. */
    public function note(Request $r, Chat $chat)
    {
        $d = $r->validate(['token' => ['required', 'string', 'max:64'], 'note' => ['required', 'string', 'max:2000'], 'user' => ['nullable', 'integer', Rule::in(ChatShare::staff()->keys())]]);
        $m = ChatMessage::firstOrCreate(['chat_id' => $chat->id, 'token' => $d['token']], ['user_id' => $r->user()->id, 'from' => 'note', 'kind' => 'text', 'text' => trim($d['note']), 'sent_at' => now()]);
        $m->wasRecentlyCreated && isset($d['user']) && ChatShare::give($chat, ChatShare::staff()[$d['user']], $r->user());

        return $this->answer($r, $chat);
    }

    public function unnote(Request $r, Chat $chat, ChatMessage $message)
    {
        abort_unless($message->chat_id === $chat->id && $message->from === 'note', 404);
        abort_unless($message->user_id === $r->user()->id || $r->user()->isAdmin(), 403);
        $message->delete();

        return $this->answer($r, $chat);
    }

    /** Siapa yang dapat chat baru secara automatik. */
    public function staff(Request $r)
    {
        $ids = $r->validate(['staff' => ['nullable', 'array'], 'staff.*' => ['integer', Rule::in(ChatShare::staff()->keys())]])['staff'] ?? [];
        $t = $r->user()->team;
        $t->update(['settings' => ['chat_staff' => array_values(array_unique(array_map('intval', $ids)))] + ($t->settings ?? [])]);
        Chat::waiting()->whereNull('user_id')->orderBy('waiting_at')->limit(500)->get()->each(ChatShare::share(...));

        return back()->with('ok', $ids ? __('New chats are now shared between the ticked staff.') : __('New chats are no longer shared automatically.'));
    }

    /** Chat dengan pembeli satu order. */
    public function open(Order $order)
    {
        abort_unless($order->market_shop_id ? Client::ALL[$order->shop->market]::CHAT : WhatsAppLink::exists(), 404);
        try {
            return redirect()->route('chats.show', [ChatDesk::open($order), 'show' => 'all']);
        } catch (MarketError $e) {
            return back()->withErrors(['chat' => $e->getMessage()]);
        }
    }

    /** Fail yang pembeli hantar. Hanya bunyi, video dan PDF dibuka terus, yang lain dimuat turun. */
    public function file(Chat $chat, ChatMessage $message)
    {
        $f = (string) $message->ref;
        abort_unless($message->chat_id === $chat->id && preg_match(WaChat::FILE, $f) && explode('/', $f)[1] === (string) $chat->team_id && Storage::disk('local')->exists($f), 404);
        $name = Str::limit(preg_replace('/[\\x00-\\x1f\/\\\\%"]+/', '_', $message->title ?: 'whatsapp-'.$message->id.'.'.pathinfo($f, PATHINFO_EXTENSION)), 150, '');
        $open = $message->mime && $message->mime !== 'application/octet-stream';

        return response()->file(Storage::disk('local')->path($f), ['Content-Type' => $open ? $message->mime : 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=604800',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; media-src 'self'; object-src 'self'; frame-ancestors 'none'", 'Content-Disposition' => HeaderUtils::makeDisposition($open ? 'inline' : 'attachment', $name, Str::ascii($name) ?: 'fail')]);
    }

    /** Cuba lagi ambil gambar atau fail yang gagal. */
    public function fetch(Request $r, Chat $chat, ChatMessage $message)
    {
        abort_unless($message->chat_id === $chat->id && $chat->byWa() && $chat->link, 404);
        if ($message->media) {
            $message->update(['tries' => 0]);
            WaDesk::files($chat->link, [$message->id], 25);
        }

        return $this->answer($r, $chat);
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

        ($wa = WhatsAppLink::first()) && WaDesk::files($wa, null, 20);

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
