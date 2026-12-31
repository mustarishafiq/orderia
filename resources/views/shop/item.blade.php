@php($a = \App\Support\ShopDesk::most($p))
@php($nama = trim("$p->name $p->variant"))
<x-awam :title="$nama" :t="$t" :f="$f" :n="$n" :jumlah="$jumlah" :kongsi="[$nama.', '.rm($harga[$p->id][0][1]), $p->about ? Str::limit(Str::squish($p->about), 150) : __('Order online from :shop.', ['shop' => $t->name]), $p->photo ? $f->photo($p->photo) : null]">
<a class="ln sf-k" href="{{ route('shop', $f->slug) }}"><x-ico n="kiri" s="18" />{{ __('All products') }}</a>
<section class="kd sf-i">
    <div class="brg-g"><x-sfoto :f="$f" :p="$p" />@if (! $a)<em class="st s-out">{{ __('Sold out') }}</em>@endif</div>
    <div>
        <h1>{{ $p->name }}</h1>@if ($p->variant)<p class="kelabu">{{ $p->variant }}</p>@endif
        @if ($bintang['n'])<a class="ul-v" href="#reviews"><x-bintang :n="$bintang['avg']" /><b>{{ number_format($bintang['avg'], 1) }}</b><span class="ln">{{ trans_choice('1 review|:n reviews', $bintang['n'], ['n' => number_format($bintang['n'])]) }}</span></a>@endif
        <div class="sf-r"><b>{{ rm($harga[$p->id][0][1]) }}</b>@if ($harga[$p->id][0][2] === 'promo')<s><span class="sr">{{ __('Usual price') }} </span>{{ rm($p->price) }}</s><span class="st sf-jual">{{ __('Save :rm', ['rm' => rm($p->price - $harga[$p->id][0][1])]) }}</span>@endif @if ($a && $p->level() === 'low')<span class="st s-low">{{ __('Almost gone') }}</span>@endif</div>
        @if ($tangga = array_slice($harga[$p->id], 1))<div class="sf-t"><strong><x-ico n="set" s="18" />{{ __('Cheaper when you buy more') }}</strong><ul>@foreach ($tangga as $s)<li><b>{{ rm($s[1]) }}</b><small>{{ __('from :n units', ['n' => $s[0]]) }}</small></li>@endforeach</ul></div>@endif
        @if (! $a && $f->open && $f->waits)
        @if ($tunggu)<div class="ws-d"><i><x-ico n="ok" s="20" w="2.6" /></i><div><strong>{{ __('We will tell you') }}</strong><p>{{ __('The shop will WhatsApp :n when this is back in stock.', ['n' => nomborTelefon($tunggu->phone)]) }}</p><form method="post" action="{{ route('shop.wait', [$f->slug, $p->id]) }}">@csrf @method('delete')<button class="bt"><x-ico n="silang" />{{ __('Cancel request') }}</button></form></div></div>
        @else<form method="post" class="ws-f" action="{{ route('shop.wait', [$f->slug, $p->id]) }}">@csrf
            <strong><x-ico n="loceng" s="20" />{{ __('Tell me when it is back') }}</strong>
            <label class="sf-x" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
            <label class="md"><span>{{ __('Name') }} <small>{{ __('(optional)') }}</small></span><input name="name" maxlength="100" autocomplete="name" value="{{ old('name') }}"></label>
            <label class="md">{{ __('WhatsApp number') }}<input name="phone" type="tel" required maxlength="20" autocomplete="tel" inputmode="tel" value="{{ nomborTelefon(old('phone', '')) }}"></label>
            <button class="bt h besar"><x-ico n="loceng" />{{ __('Tell me') }}</button>
            <p class="kelabu">{{ __('Your number is used only for this and deleted within :n days.', ['n' => \App\Support\WaitDesk::KEEP]) }}</p></form>@endif
        @else
        <form method="post" action="{{ route('shop.cart', $f->slug) }}" data-masuk>@csrf
            @if ($a)<div class="bil" data-had="{{ $a }}"><button type="button" class="bt" data-langkah="-1" aria-label="{{ __('Less') }}"><x-ico n="tolak" /></button><input type="number" name="add[{{ $p->id }}]" value="1" min="1" max="{{ $a }}" inputmode="numeric" aria-label="{{ __('Quantity') }}"><button type="button" class="bt" data-langkah="1" aria-label="{{ __('More') }}"><x-ico n="tambah" /></button></div>@endif
            <button class="bt h besar" @disabled(! $a)><x-ico n="beg" /><span>{{ $a ? __('Add to cart') : __('Sold out') }}</span></button></form>
        @endif
        <x-scara :f="$f" /><x-waktu :t="$t" />
        @if ($p->about)<p class="sf-a">{!! nl2br(e($p->about)) !!}</p>@endif
        @if ($p->bundle)<div class="sf-s"><strong>{{ __('What is inside') }}</strong><ul>@foreach ($p->parts as $x)<li>{{ $x->pivot->qty }} x {{ trim("$x->name $x->variant") }}</li>@endforeach</ul></div>@endif
    </div>
</section>
@if ($bintang['n'])
<section class="kd ul-o" id="reviews"><div><h2>{{ __('What buyers say') }}</h2><x-taburan :s="$bintang" /><p class="kelabu">{{ __('Only people who bought it here can review. The shop checks each review before it appears.') }}</p></div>
<div>@foreach ($ulasan as $v)<article><div class="ul-t"><x-bintang :n="$v->stars" /><span class="kelabu">{{ tarikh($v->sent_at) }}</span></div><strong>{{ $v->who() }}</strong>@if ($v->text)<p>{!! nl2br(e($v->text)) !!}</p>@endif @if ($v->photo)<a class="ul-x" href="{{ $f->photo($v->photo) }}" target="_blank" aria-label="{{ __('Open the photo') }}"><img src="{{ $f->photo($v->photo) }}" alt="" loading="lazy"></a>@endif @if ($v->reply)<div class="ul-b"><strong>{{ __('Reply from :shop', ['shop' => $t->name]) }}</strong><p>{!! nl2br(e($v->reply)) !!}</p></div>@endif</article>@endforeach
{{ $ulasan->links('pager') }}</div></section>
@endif
@if ($lain->isNotEmpty())<h2 class="sf-j">{{ __('You may also like') }}</h2><div class="sf-g empat">@foreach ($lain as $x)<x-sbrg :f="$f" :p="$x" :steps="$harga[$x->id]" :n="$qty[$x->id] ?? 0" :nilai="$nilai[$x->id] ?? null" />@endforeach</div>@endif
</x-awam>
