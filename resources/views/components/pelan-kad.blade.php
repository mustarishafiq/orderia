{{-- Satu pelan. Harga bulanan dan tahunan ada kedua-duanya, dan pilihan tempoh di atas senarai menentukan yang mana nampak. --}}
@props(['p', 'i' => 0, 'kini' => false, 'tutup' => false])
<article @class(['pl', 'pl'.($i % 3), 'kini' => $kini, 'tutup' => $tutup])>
    <header><i><x-ico :n="['beg', 'kedai', 'gudang'][$i % 3]" s="22" /></i><h3>{{ $p->name }}</h3>@if ($kini)<span class="st b-ok">{{ __('Your plan') }}</span>@elseif ($tutup)<span class="st s-off">{{ __('Not on offer') }}</span>@endif</header>
    <p class="pl-h" data-b="1"><strong>{{ rm($p->month) }}</strong><span>{{ __('a month') }}</span></p>
    <p class="pl-h" data-b="12">@if ($p->year)<strong>{{ rm($p->year) }}</strong><span>{{ __('a year') }}</span>@else<strong>{{ rm($p->month) }}</strong><span>{{ __('a month only') }}</span>@endif</p>
    <ul>@foreach ($p->lines() as $x)<li><x-ico n="ok" s="17" w="2.6" />{{ $x }}</li>@endforeach</ul>
    {{ $slot }}
</article>
