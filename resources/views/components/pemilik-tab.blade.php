@props(['t'])
@php($salah = \App\Models\SubBill::withoutGlobalScope('team')->stuck()->count())
<nav class="tabs la-n" aria-label="{{ __('Subscriptions') }}">@foreach (['owner' => __('Shops'), 'owner.bills' => __('Payments'), 'owner.plans' => __('Plans'), 'owner.settings' => __('Settings')] as $k => $n)<a href="{{ route($k) }}" @class(['merah' => $k === 'owner.bills' && $salah]) @if ($t === $k) aria-current="page" @endif>{{ $n }}@if ($k === 'owner.bills' && $salah)<em>{{ $salah }}</em>@endif</a>@endforeach</nav>
