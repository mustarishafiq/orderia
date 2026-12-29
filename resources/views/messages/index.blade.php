@php($names = \App\Support\Message\BuyerText::names())
<x-layout :title="__('Messages to buyers')" at="messages">
<section class="kd jadual-kd">
    <div class="atas-k"><nav class="tabs" aria-label="{{ __('Messages to buyers') }}"><a href="{{ route('messages') }}" @if ($show === 'all') aria-current="page" @endif>{{ __('All') }}</a><a @class(['merah' => $failed]) href="{{ route('messages', ['show' => 'failed']) }}" @if ($show === 'failed') aria-current="page" @endif>{{ __('Not sent') }}@if ($failed)<em>{{ number_format($failed) }}</em>@endif</a></nav>
        @can('admin')<a class="bt" href="{{ route('notices') }}"><x-ico n="tetapan" /><span>{{ __('Settings') }}</span></a>@endcan</div>
    @if ($list->isEmpty())
    <div class="kosong besar"><x-ico n="hantar" s="40" /><strong>{{ $show === 'failed' ? __('Every message went out.') : __('No messages yet.') }}</strong><p>{{ $show === 'failed' ? __('Messages that fail show up here with the reason.') : __('Choose what buyers are told, and the messages show up here.') }}</p></div>
    @else
    @if ($show === 'failed' && $fresh > 1)<div class="lagi-s"><p class="kelabu">{{ __('Press the reason to read it in full.') }}</p><button type="button" class="bt l" data-buka="p-semua"><x-ico n="hantar" />{{ __('Send all again') }}</button></div>@endif
    <div class="mesej2">@foreach ($list as $m)<x-pesanan :m="$m" :names="$names" :again="$show === 'failed'" />@endforeach</div>
    @endif
    {{ $list->links('pager') }}
</section>
@if ($list->contains(fn ($m) => $m->error))<x-sebab />@endif
@if ($show === 'failed' && $fresh > 1)
<x-panel id="p-semua" :title="__('Send all again?')"><form method="post" action="{{ route('messages.all') }}">@csrf
    <p>{{ trans_choice(':n failed message from the last 2 days will be sent again.|:n failed messages from the last 2 days will be sent again.', $fresh, ['n' => number_format($fresh)]) }}</p><p class="nota-kos jarak-a"><x-ico n="amaran" s="18" /><span>{{ __('Fix the cause first. A number without WhatsApp will fail again.') }}</span></p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="hantar" />{{ __('Send all again') }}</button></div></form></x-panel>
@endif
</x-layout>
