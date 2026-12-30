{{-- Panduan mula di dashboard. Penuh untuk kedai yang belum ada order, ringkas selepas itu. --}}
@props(['g', 'penuh' => false])
@php
    use App\Support\Guide;
    $n = $g->count(); $semua = count(Guide::STEPS); $kini = $g->next();
    $o = \App\Models\Platform::mine();
    $lagi = [['move', 'naik', 'c', __('Move from another system'), __('Bring your products, customers and old orders')], ['courier', 'lori', 'a', __('Courier booking'), __('Compare prices and book pickups')], ['shopfront', 'beg', 'b', __('Online shop'), __('One link where buyers order by themselves')], ['gateway', 'kad', 'c', __('Online payment'), __('Online banking, card and e-wallet')], ['notices', 'wa', 'a', __('Messages to buyers'), __('Tracking numbers by WhatsApp and email')], ['staff', 'orang', 'b', __('Add staff'), __('Everyone logs in with their own account')]];
@endphp
@if ($g->finished())
<section class="kd mu-r"><i class="mu-i"><x-ico n="ok" s="24" w="2.6" /></i><div><h2>{{ __('Your shop is up and running') }}</h2><p>{{ __('All :n steps are done and your first parcel is on its way.', ['n' => $semua]) }}</p></div>@if ($g->on)<form method="post" action="{{ route('guide') }}">@csrf<button class="bt h" name="do" value="on"><x-ico n="ok" />{{ __('Close the guide') }}</button></form>@endif</section>
@elseif (! $penuh)
<section class="kd mu-r"><i class="mu-i"><x-ico :n="Guide::icon($kini)" s="24" /></i><div><h2>{{ Guide::title($kini) }}</h2><p>{{ __(':a of :b steps done', ['a' => $n, 'b' => $semua]) }}</p><b class="mu-b" aria-hidden="true"><i style="width: {{ $n / $semua * 100 }}%"></i></b></div>
    <div class="mu-t"><a class="bt" href="{{ route('home', ['guide' => 1]) }}"><x-ico n="senarai" />{{ __('All steps') }}</a>@php([$i, $t, $u] = Guide::go($kini)[0])<a class="bt h" href="{{ $u }}"><x-ico :n="$i" />{{ $t }}</a></div></section>
@else
<section class="mu-a"><div><h2>{{ __('Welcome, :n', ['n' => Str::before(auth()->user()->name, ' ')]) }}</h2><p>{{ __('Five short steps and your first parcel is out the door. Each one ticks itself off when it is done.') }}</p>
    <div class="mu-k"><b class="mu-b" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $semua }}" aria-valuenow="{{ $n }}" aria-label="{{ __('Setup progress') }}"><i style="width: {{ $n / $semua * 100 }}%"></i></b><strong>{{ __(':a of :b done', ['a' => $n, 'b' => $semua]) }}</strong></div></div><img src="{{ asset('img/masuk.webp') }}" alt="" width="673" height="640"></section>
<div class="g2 mu-g">
<section class="kd mu-l"><h2>{{ __('Set up your shop') }}</h2>
    <ol>@foreach (Guide::STEPS as $k)@php($siap = $g->done[$k])<li @class(['mu-ok' => $siap])><details name="langkah" @if ($k === $kini) open @endif><summary><i class="k{{ ['a', 'b', 'c'][$loop->index % 3] }}"><x-ico :n="$siap ? 'ok' : Guide::icon($k)" s="21" :w="$siap ? 2.8 : 2" /></i><strong>{{ Guide::title($k) }}</strong>@if ($siap)<span class="st b-ok">{{ __('Done') }}</span>@endif<x-ico n="bawah" s="18" /></summary>
        <div class="mu-d"><p>{{ Guide::text($k) }}</p><div class="mu-t">@foreach (Guide::go($k) as [$i, $t, $u])<a @class(['bt', 'h' => $loop->first && $k === $kini]) href="{{ $u }}"><x-ico :n="$i" />{{ $t }}</a>@endforeach @if ($k === 'market' && ! $siap)<form method="post" action="{{ route('guide') }}">@csrf<button class="bt" name="do" value="skip"><x-ico n="silang" />{{ __('I do not sell there') }}</button></form>@endif</div></div></details></li>@endforeach</ol>
    @if ($g->on)<form class="mu-h" method="post" action="{{ route('guide') }}">@csrf<span class="kelabu">{{ __('Know your way around already?') }}</span><button class="bt" name="do" value="on"><x-ico n="silang" />{{ __('Hide this guide') }}</button></form>@endif
</section>
<section class="kd"><h2>{{ __('When you are ready') }}</h2><div class="st-b">@foreach ($lagi as [$r, $i, $w, $t, $d])<a href="{{ $r === 'staff' ? route('settings').'#staff' : route($r) }}"><i class="ikon-g k{{ $w }}"><x-ico :n="$i" s="21" /></i><span><strong>{{ $t }}</strong><small>{{ $d }}</small></span><x-ico n="kanan" s="16" /></a>@endforeach</div>
    @if ($o->on && $o->phone)<a class="bt mu-w" href="https://wa.me/{{ $o->phone }}" target="_blank" rel="noopener"><x-ico n="wa" />{{ __('Need help? Ask us') }}</a>@endif</section>
</div>
@endif
