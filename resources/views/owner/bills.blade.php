<x-layout :title="__('Subscriptions')" at="owner">
<x-pemilik-tab t="owner.bills" />
<div class="by-j">
    <section class="kd"><i class="ka"><x-ico n="duit" s="22" /></i><div><span>{{ __('Received this month') }}</span><strong>{{ rm($hari) }}</strong></div></section>
    <section class="kd"><i class="kc"><x-ico n="kalendar" s="22" /></i><div><span>{{ __('Received this year') }}</span><strong>{{ rm($tahun) }}</strong></div></section>
    @if ($cuba)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ __('These are test payments. No money came in.') }}</span></p>@endif
</div>
@foreach ($stuck as $b)<section class="kd perlu la-q"><i><x-ico n="amaran" s="22" /></i><div><strong>{{ __(':s paid a different amount', ['s' => $b->team->name]) }}</strong><p>{{ __('No time was added. The bill was :rm for :p.', ['rm' => rm($b->amount), 'p' => "$b->plan_name, ".$b->length()]) }} {{ $b->ref }}</p></div><form method="post" action="{{ route('owner.solve', $b->id) }}">@csrf<button class="bt" name="do" value="done"><x-ico n="pulang" />{{ __('Refunded') }}</button><button class="bt h" name="do" value="accept"><x-ico n="ok" />{{ __('Accept it') }}</button></form></section>@endforeach
<section class="kd jadual-kd"><div class="la-h kh"><h2>{{ __('Payments and receipts') }}</h2>@if ($list->isNotEmpty())<a class="bt" href="{{ route('owner.csv') }}"><x-ico n="turun" />{{ __('Download') }}</a>@endif</div>
    @forelse ($list as $b)<div class="la-b"><i><x-ico :n="$b->how === 'bank' ? 'bank' : (\App\Models\Payment::METHOD_ICONS[$b->method ?? 'other'] ?? 'kad')" s="21" /></i><div><strong><a href="{{ route('owner.shop', $b->team_id) }}">{{ $b->team->name }}</a></strong><span class="kelabu">{{ $b->plan_name }}, {{ $b->length() }}</span></div><div class="hujung"><strong>{{ rm($b->amount) }}</strong><small class="kelabu">{{ tarikh($b->paid_at) }}</small></div>@if ($b->number)<a class="bt rk" href="{{ route('owner.receipt', $b->id) }}" target="_blank"><x-ico n="cetak" /><span>{{ __('Receipt') }}</span></a>@endif</div>
    @empty<div class="kosong besar"><x-ico n="kad" s="40" /><strong>{{ __('No payments yet') }}</strong><p>{{ __('Payments show up here as soon as a shop pays.') }}</p></div>@endforelse
    {{ $list->links('pager') }}
</section>
</x-layout>
