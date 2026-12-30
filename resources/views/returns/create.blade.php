@php($q = old('qty'))
@php($kn = $o->atCounter() && Gate::check('sales'))
<x-layout :title="__('Return for #:n', ['n' => $o->number])" at="returns" :back="route('orders.show', $o)">
<form method="post" class="gm" data-pulang data-max="{{ $max }}" data-kadar="{{ $o->subtotal ? max(0, $o->subtotal - $o->discount) / $o->subtotal : 0 }}">@csrf
    <input type="hidden" name="token" value="{{ old('token', Str::random(32)) }}">
    <div class="gl">
        <section class="kd"><h2>{{ __('Why is it coming back?') }}</h2>
            <div class="sumber sebab">@foreach (\App\Models\OrderReturn::reasonNames() as $k => $n)<label><input type="radio" name="reason" value="{{ $k }}" required @checked(old('reason', $o->status === 'shipped' ? 'undelivered' : null) === $k)><i class="ikon-r r-{{ $k }}"><x-ico :n="\App\Models\OrderReturn::REASONS[$k]" /></i><span>{{ $n }}</span></label>@endforeach</div></section>
        <section class="kd"><div class="kh"><h2>{{ __('Products coming back') }}</h2><button type="button" class="bt" data-semua-barang><x-ico n="ok" />{{ __('All') }}</button></div>
            <div class="baris">@foreach ($o->items as $i)@if ($m = $left[$i->id] ?? 0)
                <div class="pr" data-barang data-harga="{{ $i->price }}"><x-pic :p="$i->product" :name="$i->name" s="52" /><div><strong>{{ $i->name }}</strong><span class="kelabu">{{ $i->variant ? $i->variant.', ' : '' }}{{ rm($i->price) }}</span><span class="kelabu">{{ __('Up to :n units', ['n' => $m]) }}</span></div>
                <div class="bil"><button type="button" class="bt x" data-langkah="-1" aria-label="{{ __('Less :p', ['p' => $i->name]) }}"><x-ico n="tolak" /></button><input type="number" name="qty[{{ $i->id }}]" min="0" max="{{ $m }}" inputmode="numeric" value="{{ $q === null ? ($o->status === 'shipped' || array_sum($left) === 1 ? $m : 0) : (int) ($q[$i->id] ?? 0) }}" aria-label="{{ __('Quantity of :p', ['p' => trim($i->name.' '.$i->variant)]) }}"><button type="button" class="bt l" data-langkah="1" aria-label="{{ __('More :p', ['p' => $i->name]) }}"><x-ico n="tambah" /></button></div></div>
            @endif @endforeach</div></section>
        <section class="kd medan2">@unless ($o->atCounter())<label class="md"><span>{{ __('Return tracking') }} <small>{{ __('(optional)') }}</small></span><input name="tracking" maxlength="60" autocapitalize="characters" autocomplete="off" value="{{ old('tracking') }}"></label>@endunless
            <label class="md {{ $o->atCounter() ? 'pj' : '' }}"><span>{{ __('Note') }} <small>{{ __('(optional)') }}</small></span><input name="note" maxlength="500" value="{{ old('note') }}"></label></section>
    </div>
    <section class="kd ringkas">
        <h2>{{ __('What happens next?') }}</h2>
        @can('sales')
        <div class="bayar">
            @foreach ([$kn ? [1, 'kedai', 'a', __('Goods are here now'), __('Stock and money are settled at once')] : [1, 'kotak', 'a', __('Parcel comes back'), __('Checked first, then stock and money')], [0, 'duit', 'b', __('Refund only'), __('The customer keeps the product')]] as [$v, $i, $w, $n, $t])
            @if ($v || $max)<label><input type="radio" name="parcel" value="{{ $v }}" @checked((int) old('parcel', 1) === $v)><i class="k{{ $w }}"><x-ico :n="$i" s="22" /></i><span><strong>{{ $n }}</strong><small>{{ $t }}</small></span><em><x-ico n="ok" s="14" w="3" /></em></label>@endif
            @endforeach
        </div>
        @if ($kn)<label class="tik" data-elok><input type="hidden" name="good" value="0"><input type="checkbox" name="good" value="1" @checked(old('good', '1') === '1')><span>{{ __('The goods can be sold again') }}</span></label>@endif
        @if ($max)
        <label class="md">{{ __('Money to refund (RM)') }}<input name="refund" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" data-duit value="{{ old('refund', '0.00') }}"></label>
        <p class="kelabu petua">{{ $o->shipping ? __('Up to :rm. Shipping is not included unless you add it.', ['rm' => rm($max)]) : __('Up to :rm.', ['rm' => rm($max)]) }}</p>
        @if ($kn)<label class="md jarak-b">{{ __('Give the money back by') }}<select name="back">@if ($till)<option value="cash" @selected(old('back', $o->pay_by) === 'cash')>{{ __('Cash from the till') }}</option>@endif<option value="other" @selected(old('back', $o->pay_by) !== 'cash')>{{ __('Bank transfer or other way') }}</option></select></label>@unless ($till)<p class="kelabu petua">{{ __('Open the counter first to give cash from the till.') }}</p>@endunless @endif
        @else
        <p class="catat">{{ $o->paid_at ? __('Everything paid on this order was already refunded.') : __('Nothing to refund because this order is not paid yet.') }}</p>
        @endif
        @else
        <input type="hidden" name="parcel" value="1"><p class="kelabu">{{ __('Check the parcel in on the next screen. The sales team confirms any refund.') }}</p>
        @endcan
        <button class="bt h besar"><x-ico n="ok" />{{ $kn ? __('Finish return') : __('Save return') }}</button>
    </section>
</form>
</x-layout>
