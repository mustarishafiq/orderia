@php($most = \App\Support\PointDesk::most($c->points, $p))
<section class="kd mg-s"><div class="mg-a"><i><x-ico n="ganjar" s="26" /></i><div><h2>{{ trans_choice(':n point|:n points', $c->points, ['n' => number_format($c->points)]) }}</h2><p class="kelabu">{{ $p->on ? __('Worth :rm', ['rm' => rm(\App\Support\PointDesk::worth($c->points, $p))]) : __('Reward points are turned off.') }}</p></div>
    <div class="mg-b">@if ($most)<button type="button" class="bt h" data-buka="p-tukar"><x-ico n="tag" />{{ __('Exchange') }}</button>@endif @can('admin')<button type="button" class="bt" data-buka="p-mata"><x-ico n="ubah" />{{ __('Change points') }}</button>@endcan</div></div>
    @foreach ($codes as $k)
    <div class="mg-c"><div><strong class="kod-t">{{ $k->code }}</strong><span>{{ __(':x off, valid until :d', ['x' => $k->offText(), 'd' => tarikh($k->ends_on)]) }}</span></div>
        <div class="mg-b"><button type="button" class="bt" data-salin="{{ $k->code }}"><x-ico n="salin" /><span>{{ __('Copy') }}</span></button><form method="post" action="{{ route('points.undo', $k) }}">@csrf @method('delete')<button class="bt"><x-ico n="pulang" />{{ __('Turn back into points') }}</button></form></div></div>
    @endforeach
    @if ($moves->isNotEmpty())
    @php($baris = fn ($m) => view('customers.gerak', ['m' => $m]))
    <ul class="mg-l">@foreach ($moves->take(5) as $m){{ $baris($m) }}@endforeach</ul>
    @if ($moves->count() > 5)<details class="mg-d"><summary><x-ico n="bawah" s="18" />{{ __('Older points') }}</summary><ul class="mg-l">@foreach ($moves->skip(5) as $m){{ $baris($m) }}@endforeach</ul></details>@endif
    @else<p class="kelabu mg-n">{{ __('No points yet. They are added when an order is completed.') }}</p>@endif
</section>
@if ($most)<x-panel id="p-tukar" :title="__('Exchange points')"><p class="kelabu">{{ __('The code only works with :t, once, within :n days. Unused codes turn back into points.', ['t' => nomborTelefon($c->phone), 'n' => \App\Support\PointDesk::DAYS]) }}</p>
    <x-tukar-mata :url="route('points.swap', $c)" :p="$p" :c="$c" :most="$most"><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="tag" />{{ __('Make a code') }}</button></div></x-tukar-mata></x-panel>@endif
@can('admin')<x-panel id="p-mata" :title="__('Change points')"><form method="post" action="{{ route('points.adjust', $c) }}">@csrf
    <label class="md">{{ __('Points to add') }}<input type="number" name="points" required step="1" inputmode="text" value="{{ old('points') }}" placeholder="50"><small>{{ __('Use a minus sign to take points away, for example -50.') }}</small></label>
    <label class="md">{{ __('Reason') }}<input name="note" maxlength="120" value="{{ old('note') }}" placeholder="{{ __('For example, a birthday gift') }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>@endcan
