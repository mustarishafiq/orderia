@props(['steps', 'p', 'short' => false])
{{-- Harga seunit hari ini, harga biasa yang dipotong, dan harga borong kalau ada. --}}
@php($borong = array_values(array_filter($steps, fn ($s) => $s[2] === 'tier')))
<b class="hrg">{{ rm($steps[0][1]) }}</b>@if ($steps[0][2] === 'promo') <s class="hrg-l"><span class="sr">{{ __('Usual price') }} </span>{{ rm($p->price) }}</s>@endif @if ($borong) <span class="hrg-b"><x-ico n="set" s="14" /><span>@foreach ($short ? [$borong[0]] : $borong as $s)<span>{{ __(':n+ :rm', ['n' => $s[0], 'rm' => rm($s[1])]) }}</span> @endforeach</span></span>@endif
