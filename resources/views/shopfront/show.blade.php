@php($v = fn ($k) => old($k, $f->$k))
@php($c = fn ($k) => $errors->any() && old('slug') !== null ? (bool) old($k) : $f->$k)
@php($asas = preg_replace('~^https?://~', '', url('s')).'/')
<x-layout :title="__('Online shop')" at="shopfront">
<div class="g2 sf-s2">
<form method="post" class="gl" enctype="multipart/form-data">@csrf @method('put')
    <section class="kd"><h2>{{ __('Shop page') }}</h2><p class="kelabu">{{ __('What buyers see at the top of your shop.') }}</p><div class="medan2">
        <label class="md pj">{{ __('Shop address') }}<span class="sf-al"><span>{{ $asas }}</span><input name="slug" required minlength="3" maxlength="30" autocapitalize="none" autocomplete="off" spellcheck="false" value="{{ $v('slug') }}"></span>@if ($f->exists)<small>{{ __('Links you shared before stop working if you change this.') }}</small>@endif</label>
        <label class="md pj"><span>{{ __('Short introduction') }} <small>{{ __('(optional)') }}</small></span><textarea name="intro" rows="2" maxlength="200" placeholder="{{ __('Example: Homemade snacks, sent out every day.') }}">{{ $v('intro') }}</textarea></label>
        <label class="foto pj">@if ($f->banner)<img class="pic lebar" src="{{ gambar($f->banner) }}" alt="" data-lihat>@else<span class="pic w0" style="--s: 72px" data-lihat aria-hidden="true"><x-ico n="foto" s="26" /></span>@endif<span><strong>{{ $f->banner ? __('Change cover photo') : __('Add a cover photo') }}</strong><small>{{ $f->banner ? __('A wide photo works best.') : __('Without one, your product photos are shown.') }}</small></span><input type="file" name="banner" accept="image/jpeg,image/png,image/webp" data-foto class="sr"></label>
        @if ($f->banner)<label class="tik pj"><input type="checkbox" name="no_banner" value="1"><span>{{ __('Remove the cover photo') }}</span></label>@endif
    </div>
        <label class="suis sf-wk"><input type="checkbox" role="switch" name="hours" value="1" @checked($jam->on && $jam->shop) @disabled(! $jam->on)><span>{{ __('Show opening hours') }}<small>{{ $jam->on ? $jam->says() : __('Buyers see whether you are open, and when you open again.') }}</small></span></label>
        <a class="ln" href="{{ route('hours') }}"><x-ico n="jam" s="17" />{{ $jam->on ? __('Change opening hours') : __('Set opening hours') }}</a>
        <label class="suis sf-wk"><input type="checkbox" role="switch" name="reviews" value="1" @checked($c('reviews'))><span>{{ __('Product reviews') }}<small>{{ __('Buyers can review what they received. You check each one before it appears.') }}</small></span></label>
        @if ($f->exists)<a class="ln" href="{{ route('reviews') }}"><x-ico n="bintang" s="17" />{{ __('See reviews') }}</a>@endif
        <label class="suis sf-wk"><input type="checkbox" role="switch" name="baskets" value="1" @checked($c('baskets'))><span>{{ __('Cart reminders') }}<small>{{ __('Buyers who leave at checkout are listed so you can remind them on WhatsApp. They can untick it.') }}</small></span></label>
        @if ($f->exists)<a class="ln" href="{{ route('baskets') }}"><x-ico n="jam" s="17" />{{ __('See unfinished carts') }}</a>@endif
        <label class="suis sf-wk"><input type="checkbox" role="switch" name="waits" value="1" @checked($c('waits'))><span>{{ __('Back in stock requests') }}<small>{{ __('Buyers can leave a number on a sold out product. You get a list to tell when the stock arrives.') }}</small></span></label>
        @if ($f->exists)<a class="ln" href="{{ route('waits') }}"><x-ico n="loceng" s="17" />{{ __('See who is waiting') }}</a>@endif
    </section>
    <section class="kd"><h2>{{ __('Delivery') }}</h2>
        <label class="suis"><input type="checkbox" role="switch" name="deliver" value="1" @checked($c('deliver'))><span>{{ __('Send by courier') }}<small>{{ $hantar ? __('The courier and charge follow your courier rules.') : __('No courier is switched on in Settings yet.') }}</small></span></label>
        <label class="suis"><input type="checkbox" role="switch" name="pickup" value="1" @checked($c('pickup'))><span>{{ __('Self pickup') }}<small>{{ $t->address ? __('At :a', ['a' => Str::limit($t->address, 70)]) : __('Add the shop address in Settings so buyers know where to go.') }}</small></span></label>
        <a class="ln" href="{{ route('settings') }}"><x-ico n="tetapan" s="17" />{{ __('Couriers and shipping charge') }}</a>
    </section>
    <section class="kd"><h2>{{ __('Payment') }}</h2>
        <label class="suis"><input type="checkbox" role="switch" name="online" value="1" @checked($gerbang && $c('online')) @disabled(! $gerbang)><span>{{ __('Online payment') }}<small>{{ $gerbang ? ($gerbang->demo ? __('Trial mode, with a sample bank.') : ($gerbang->test ? __(':g in test mode. Buyers do not see it yet.', ['g' => $gerbang->name()]) : __('Through :g. The order is confirmed by itself.', ['g' => $gerbang->name()]))) : __('Bank, card or e-wallet. The order is confirmed by itself.') }}</small></span></label>
        @if (! $gerbang)<a class="bt l by-s" href="{{ route('gateway') }}"><x-ico n="sambung" />{{ __('Connect Billplz or CHIP') }}</a>@endif
        <label class="suis"><input type="checkbox" role="switch" name="cod" value="1" @checked($c('cod'))><span>{{ __('Cash on delivery') }}<small>{{ __('The buyer pays when the parcel arrives.') }}</small></span></label>
        <label class="suis"><input type="checkbox" role="switch" name="bank" value="1" @checked($c('bank')) data-tunjuk-bank><span>{{ __('Bank transfer') }}<small>{{ __('Buyers see this account, pay, and send the receipt. You confirm it.') }}</small></span></label>
        <div class="medan2" data-bank>
            <label class="md">{{ __('Bank') }}<input name="bank_name" maxlength="60" list="bank" autocomplete="off" value="{{ $v('bank_name') }}"><datalist id="bank">@foreach (['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank', 'Hong Leong Bank', 'AmBank', 'Bank Islam', 'Bank Rakyat', 'Bank Muamalat', 'BSN', 'Alliance Bank', 'Affin Bank', 'Agrobank'] as $b)<option value="{{ $b }}"></option>@endforeach</datalist></label>
            <label class="md">{{ __('Account number') }}<input name="bank_account" maxlength="24" inputmode="numeric" autocomplete="off" value="{{ $v('bank_account') }}"></label>
            <label class="md pj">{{ __('Account holder') }}<input name="bank_holder" maxlength="100" autocomplete="off" value="{{ $v('bank_holder') }}"></label></div>
        <button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button>
    </section>
</form>
<div class="gl">
<section class="kd">
    <div class="sambung {{ $f->open ? 'hidup' : '' }}"><i class="ikon-b"><x-ico n="beg" s="22" /></i><div><strong>{{ $f->open ? __('Your shop is open') : __('Your shop is closed') }}</strong><p class="kelabu">{{ $f->open ? __('Orders come straight into Orderia.') : ($kurang ?: __('Ready to open.')) }}</p></div></div>
    @if ($f->exists)
    <div class="salin-m"><input readonly value="{{ $f->url() }}" aria-label="{{ __('Shop link') }}"><button type="button" data-salin="{{ $f->url() }}" title="{{ __('Copy') }}"><x-ico n="salin" /><span class="sr">{{ __('Copy') }}</span></button></div>
    <div class="sf-3"><a class="bt" href="{{ $f->url() }}" target="_blank"><x-ico n="mata" />{{ $f->open ? __('See shop') : __('Preview') }}</a><a class="bt" href="{{ route('shopfront.poster') }}" target="_blank"><x-ico n="qr" />{{ __('QR poster') }}</a><a class="bt" href="https://wa.me/?text={{ rawurlencode(__('Order from :shop here: :url', ['shop' => $t->name, 'url' => $f->url()])) }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('Share') }}</a></div>
    <form method="post" class="sf-on">@csrf<input type="hidden" name="open" value="{{ $f->open ? 0 : 1 }}"><button @class(['bt', 'besar', 'h' => ! $f->open, 'x' => $f->open]) @disabled(! $f->open && $kurang)><x-ico :n="$f->open ? 'jeda' : 'main'" />{{ $f->open ? __('Close the shop') : __('Open the shop') }}</button></form>
    @endif
</section>
@if ($f->exists)
<section class="kd"><h2>{{ __('Last 30 days') }}</h2>
    <div class="sf-d"><div><i class="ka"><x-ico n="order" s="21" /></i><span><small>{{ __('Orders') }}</small><b>{{ number_format($order) }}</b></span></div><div><i class="kb"><x-ico n="duit" s="21" /></i><span><small>{{ __('Sales') }}</small><b>{{ rm($jual) }}</b></span></div></div>
    @if ($resit)<a class="nota-kos sf-rs" href="{{ route('orders', ['tab' => 'hold', 'hold' => 'unpaid']) }}"><x-ico n="bank" s="18" /><span>{{ trans_choice(':n receipt is waiting for you to check|:n receipts are waiting for you to check', $resit, ['n' => $resit]) }}</span><x-ico n="kanan" s="16" /></a>@endif
</section>
@endif
<section class="kd"><div class="kh"><h2>{{ __('Products in the shop') }}</h2><span class="kelabu">{{ __(':a of :b', ['a' => number_format($ada), 'b' => number_format($semua)]) }}</span></div>
    @if ($contoh->isNotEmpty())<div class="sf-m">@foreach ($contoh as $p)<x-pic :p="$p" s="56" title="{{ $p->name }}" />@endforeach</div>@else<p class="kelabu">{{ __('Nothing is shown yet.') }}</p>@endif
    <a class="bt l" href="{{ route('shopfront.products') }}"><x-ico n="senarai" />{{ __('Choose products') }}</a>
</section>
</div></div>
</x-layout>
