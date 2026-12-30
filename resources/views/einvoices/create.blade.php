@php($t = old('type', $b['type']))
@php($v = fn ($k) => old($k, $b[$k] ?? ''))
<x-layout :title="__('e-Invoice for #:n', ['n' => $o->number])" at="einvoices" :back="route('orders.show', $o)">
<form method="post" class="gm ei-f">@csrf
<div class="gl">
    @if ($old)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('LHDN rejected the last one: :why', ['why' => $old->why() ?: '-']) }}</span></p>@endif
    <section class="kd"><h2>{{ __('Who is the buyer?') }}</h2>
        <div class="tiga">@foreach (['person' => ['orang', __('Individual')], 'company' => ['bank', __('Company')], 'foreign' => ['nota', __('Foreigner')]] as $k => [$i, $n])<label><input type="radio" name="type" value="{{ $k }}" @checked($t === $k)><x-ico :n="$i" s="24" /><span>{{ $n }}</span></label>@endforeach</div>
        <div class="medan2 ei-m2">
            <label class="md pj"><span class="bk-c">{{ __('Name') }}</span><input name="name" required maxlength="200" autocomplete="off" value="{{ $v('name') }}"></label>
            <label class="md"><span class="j-person">{{ __('MyKad number') }}</span><span class="j-company">{{ __('Company registration number') }}</span><span class="j-foreign">{{ __('Passport number') }}</span><input name="id_no" maxlength="20" autocomplete="off" autocapitalize="characters" value="{{ $v('id_no') }}"></label>
            <label class="md"><span>TIN <small class="j-person">{{ __('(if the buyer has it)') }}</small><small class="j-foreign">{{ __('(optional)') }}</small></span><input name="tin" maxlength="16" autocomplete="off" autocapitalize="characters" value="{{ $v('tin') }}"></label>
            <label class="md pj j-company"><span>{{ __('SST number') }} <small>{{ __('(optional)') }}</small></span><input name="sst" maxlength="35" autocomplete="off" value="{{ $v('sst') }}"></label>
        </div></section>
    <section class="kd"><h2>{{ __('Contact and address') }}</h2><div class="medan2">
        <label class="md">{{ __('Phone') }}<input name="phone" type="tel" required maxlength="20" inputmode="tel" autocomplete="off" value="{{ nomborTelefon($v('phone')) }}"></label>
        <label class="md"><span>{{ __('Email') }} <small>{{ __('(optional)') }}</small></span><input name="email" type="email" maxlength="190" autocomplete="off" value="{{ $v('email') }}"></label>
        <label class="md pj">{{ __('Address') }}<input name="address" required maxlength="300" autocomplete="off" value="{{ $v('address') }}"></label>
        <label class="md">{{ __('Postcode') }}<input name="postcode" required inputmode="numeric" pattern="[0-9]{5}" maxlength="5" autocomplete="off" value="{{ $v('postcode') }}"></label>
        <label class="md">{{ __('City') }}<input name="city" required maxlength="50" autocomplete="off" value="{{ $v('city') }}"></label>
        <label class="md pj">{{ __('State') }}<select name="state" required><option value="">{{ __('Choose a state') }}</option>@foreach (config('orderia.states') as $s)<option @selected($v('state') === $s)>{{ $s }}</option>@endforeach</select></label></div></section>
</div>
<section class="kd ringkas"><h2>{{ __('Order #:n', ['n' => $o->number]) }}</h2>
    <div class="ei-l">@foreach ($o->items as $x)<div class="du"><span>{{ $x->qty }} x {{ trim("$x->name $x->variant") }}</span><span>{{ rm($x->qty * $x->price) }}</span></div>@endforeach</div>
    @php($back = $o->returns()->whereNotNull('refunded_at')->sum('refund'))
    <div class="jumlah"><div class="du"><span>{{ __('Shipping') }}</span><span>{{ rm($o->shipping) }}</span></div>@if ($o->discount)<div class="du"><span>{{ __('Discount') }}</span><span>{{ rm(-$o->discount) }}</span></div>@endif @if ($back)<div class="du"><span>{{ __('Refunded') }}</span><span>{{ rm(-$back) }}</span></div>@endif<div class="du besar"><strong>{{ __('Total') }}</strong><strong>{{ rm($o->total - $back) }}</strong></div></div>
    <button class="bt h besar"><x-ico n="hantar" />{{ __('Send to LHDN') }}</button>
    <p class="kelabu">{{ __('You can cancel it within 72 hours if something is wrong.') }}</p></section>
</form>
</x-layout>
