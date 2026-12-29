@php($names = \App\Support\Message\BuyerText::names())
<x-layout :title="__('Messages to buyers')" at="messages">
<section class="kd jadual-kd">
    <div class="atas-k"><nav class="tabs" aria-label="{{ __('Messages to buyers') }}"><a href="{{ route('messages') }}" @if ($show === 'all') aria-current="page" @endif>{{ __('All') }}</a><a @class(['merah' => $failed]) href="{{ route('messages', ['show' => 'failed']) }}" @if ($show === 'failed') aria-current="page" @endif>{{ __('Not sent') }}@if ($failed)<em>{{ number_format($failed) }}</em>@endif</a></nav>
        @can('admin')<a class="bt" href="{{ route('notices') }}"><x-ico n="tetapan" /><span>{{ __('Settings') }}</span></a>@endcan</div>
    @if ($list->isEmpty())
    <div class="kosong besar"><x-ico n="hantar" s="40" /><strong>{{ $show === 'failed' ? __('Every message went out.') : __('No messages yet.') }}</strong><p>{{ $show === 'failed' ? __('Messages that fail show up here with the reason.') : __('Choose what buyers are told, and the messages show up here.') }}</p></div>
    @else
    <div class="mesej2">@foreach ($list as $m)<x-pesanan :m="$m" :names="$names" />@endforeach</div>
    @endif
    {{ $list->links('pager') }}
</section>
@if ($list->contains(fn ($m) => $m->error))<x-sebab />@endif
</x-layout>
