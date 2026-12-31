@php($cara = old('courier', $hantar ? 'auto' : 'self'))
@php($bayar = in_array(old('pay'), $f->pays(), true) ? old('pay') : ($f->pays()[0] ?? null))
@php($h = \App\Support\Hours::seen($t))
@php($perluEmail = in_array('online', $f->pays(), true) && \App\Support\PayDesk::offered()?->kind === 'chip')
<x-awam :title="__('Checkout')" :t="$t" :f="$f">
@if ($lines->isEmpty())
<section class="kd kosong besar"><x-ico n="beg" s="40" /><strong>{{ __('Your cart is empty.') }}</strong><p>{{ $ubah ? __('The items you chose are sold out or no longer sold.') : __('Choose something you like first.') }}</p><a class="bt h" href="{{ route('shop', $f->slug) }}"><x-ico n="kotak" />{{ __('See products') }}</a></section>
@else
<div class="sf-u"><a class="ln sf-k" href="{{ route('shop', $f->slug) }}"><x-ico n="kiri" s="18" />{{ __('Add more items') }}</a><h1>{{ __('Checkout') }}</h1></div>
@if ($ubah && ! $errors->any())<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('Your cart was updated because some items are sold out or running low.') }}</span></p>@endif
@if ($h && ! $h->open() && $n = $h->next())<p class="wb-o"><x-ico n="bulan" s="20" /><span><strong>{{ __('The shop is closed now') }}</strong>{{ __('You can still order. It will be handled when the shop opens :t.', ['t' => \App\Support\Hours::when($n)]) }}</span></p>@endif
<form method="post" class="gm" data-manual data-awam="{{ route('shop.cart', $f->slug) }}">@csrf
    <input type="hidden" name="token" value="{{ old('token', Str::random(40)) }}"><input type="hidden" name="expected" value="0"><input type="hidden" name="shipping" value=""><input type="hidden" name="channel" value="website">
    <label class="sf-x" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
    <div class="gl">
        <section class="kd"><h2>{{ __('Your items') }}</h2>
            <div class="sf-l">@foreach ($lines as $p)@php($a = \App\Support\ShopDesk::most($p))<div data-produk data-tangga="{{ \App\Support\PriceDesk::json($harga[$p->id]) }}" data-nama="{{ trim("$p->name $p->variant") }}" data-kata=""><x-sfoto :f="$f" :p="$p" s="60" />
                <div><strong>{{ $p->name }}</strong><span class="kelabu">{{ $p->variant }}</span><span class="hrg-g"><x-harga :steps="$harga[$p->id]" :p="$p" short /></span></div><b data-b></b>
                <div class="bil"><button type="button" class="bt x" data-kurang aria-label="{{ __('Less :p', ['p' => $p->name]) }}"><x-ico n="tolak" /></button><input type="number" name="qty[{{ $p->id }}]" min="0" max="{{ $a }}" inputmode="numeric" value="{{ $qty[$p->id] }}" aria-label="{{ __('Quantity of :p', ['p' => trim("$p->name $p->variant")]) }}"><button type="button" class="bt l" data-lebih aria-label="{{ __('More :p', ['p' => $p->name]) }}"><x-ico n="tambah" /></button></div></div>@endforeach</div>
            <p class="kp-s tunggu" data-had-s hidden></p>
        </section>
        <section class="kd"><h2>{{ __('How do you want to get it?') }}</h2>
            <div @class(['bayar', 'sf-2 sf-cr' => $hantar && $f->pickup])>
                @if ($hantar)<label data-auto="{{ route('shop.shipping', $f->slug) }}"><input type="radio" name="courier" value="auto" @checked($cara === 'auto')><i class="ka"><x-ico n="lori" s="22" /></i><span><strong>{{ __('Delivery') }}</strong><small data-auto-n>{{ __('Charge depends on the state') }}</small></span><b data-auto-rm hidden></b><em><x-ico n="ok" s="14" w="3" /></em></label>@endif
                @if ($f->pickup)<label><input type="radio" name="courier" value="self" data-caj="0" @checked($cara === 'self')><i class="kc"><x-ico n="kedai" s="22" /></i><span><strong>{{ __('Self pickup') }}</strong><small>{{ __('At the shop') }}</small></span><b>{{ __('Free') }}</b><em><x-ico n="ok" s="14" w="3" /></em></label>@endif</div>
            @if ($f->pickup && ($t->address || $h))<div class="sf-am" data-ambil @if ($cara !== 'self') hidden @endif>
                @if ($t->address)<div><x-ico n="pin" s="20" /><p>{{ $t->address }}<a class="ln" href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($t->address) }}" target="_blank" rel="noopener">{{ __('Open the map') }}</a></p></div>@endif
                @if ($h)<div><x-ico n="jam" s="20" /><dl>@foreach ($h->rows() as [$hari, $jam])<dt>{{ $hari }}</dt><dd>{{ $jam }}</dd>@endforeach</dl></div>@endif
            </div>@endif
        </section>
        <section class="kd"><h2>{{ __('Your details') }}</h2>
            <div class="medan2">
                <label class="md">{{ __('Name') }}<input name="name" required maxlength="100" autocomplete="name" value="{{ old('name', $isi['name'] ?? '') }}"></label>
                <label class="md">{{ __('Phone') }}<input name="phone" type="tel" required maxlength="20" autocomplete="tel" inputmode="tel" value="{{ nomborTelefon(old('phone', $isi['phone'] ?? '')) }}"></label>
                @if ($ingat)<label class="tik pj sf-ig" data-ingat="{{ route('shop.keep', $f->slug) }}"><input type="checkbox" name="remind" value="1" @checked(old('token') === null || old('remind'))><span>{{ __('Remind me on WhatsApp if I do not finish this order') }}<small>{{ __('The shop keeps your name, number and cart for up to :n days. Untick to remove them.', ['n' => \App\Support\BasketDesk::KEEP]) }}</small></span></label>@endif
                <label class="md pj" @if ($perluEmail) data-email @endif><span>{{ __('Email') }} <small>{{ __('(optional)') }}</small></span><input name="email" type="email" maxlength="190" autocomplete="email" value="{{ old('email') }}"></label>
                <label class="md pj" data-alamat>{{ __('Address') }}<input name="address" required maxlength="300" autocomplete="street-address" value="{{ old('address') }}"></label>
                <label class="md" data-alamat>{{ __('Postcode') }}<input name="postcode" required inputmode="numeric" pattern="[0-9]{5}" maxlength="5" autocomplete="postal-code" value="{{ old('postcode') }}"></label>
                <label class="md" data-alamat>{{ __('City') }}<input name="city" required maxlength="60" autocomplete="address-level2" value="{{ old('city') }}"></label>
                <label class="md pj" data-alamat>{{ __('State') }}<select name="state" required autocomplete="address-level1"><option value="">{{ __('Choose a state') }}</option>@foreach (config('orderia.states') as $s)<option @selected(old('state') === $s)>{{ $s }}</option>@endforeach</select></label>
                <label class="md pj"><span>{{ __('Note to the shop') }} <small>{{ __('(optional)') }}</small></span><textarea name="note" rows="2" maxlength="300">{{ old('note') }}</textarea></label>
            </div></section>
        <section class="kd"><h2>{{ __('How do you want to pay?') }}</h2>
            <div @class(['bayar', 'sf-2' => count($f->pays()) === 2])>
                @foreach (['online' => ['kad', 'a', __('Online payment'), __('Online banking, card or e-wallet')], 'bank' => ['bank', 'c', __('Bank transfer'), __('The account number is shown next')], 'cod' => ['duit', 'b', __('Cash on delivery'), $f->pickup ? __('Pay when you get your items') : __('Pay the courier when it arrives')]] as $v => [$i, $w, $h, $s])@continue (! in_array($v, $f->pays(), true))<label><input type="radio" name="pay" value="{{ $v }}" @checked($bayar === $v)><i class="k{{ $w }}"><x-ico :n="$i" s="22" /></i><span><strong>{{ $h }}</strong><small>{{ $s }}</small></span><em><x-ico n="ok" s="14" w="3" /></em></label>@endforeach
            </div></section>
    </div>
    <section class="kd ringkas"><h2>{{ __('Order summary') }}</h2>
        <div class="jumlah atas0">
            <div class="du"><span>{{ __('Products') }}</span><span data-sub>{{ rm($jumlah) }}</span></div>
            <div class="du"><span>{{ __('Shipping') }}</span><span data-pos></span></div>
            @if ($kod)<x-kod :url="route('shop.code', $f->slug)" />@endif
            <div class="du besar"><strong>{{ __('Total') }}</strong><strong data-total>{{ rm($jumlah) }}</strong></div>
        </div>
        @if ($mata->on)<p class="mg-e"><x-ico n="ganjar" s="19" /><span>{{ trans_choice('Collect :n point for every RM1 of products.|Collect :n points for every RM1 of products.', $mata->rate, ['n' => number_format($mata->rate)]) }}</span></p>@endif
        <button class="bt h besar" data-hantar-o @disabled(! $f->open)><x-ico n="ok" />{{ __('Place order') }}</button>
        <p class="kelabu sf-n">{{ $f->open ? __('Your details are used only by :shop for this order.', ['shop' => $t->name]) : __('Open the shop to receive orders.') }}</p>
    </section>
</form>
@endif
</x-awam>
