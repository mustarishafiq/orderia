@props(['t'])
@php($salah = \App\Models\SubBill::withoutGlobalScope('team')->stuck()->count())
@php($rosak = $t !== 'owner.backups' && \App\Support\BackupDesk::trouble())
<nav class="tabs la-n" aria-label="{{ __('Subscriptions') }}">@foreach (['owner' => __('Shops'), 'owner.bills' => __('Payments'), 'owner.plans' => __('Plans'), 'owner.backups' => __('Backups'), 'owner.settings' => __('Settings')] as $k => $n)<a href="{{ route($k) }}" @class(['merah' => ($k === 'owner.bills' && $salah) || ($k === 'owner.backups' && $rosak)]) @if ($t === $k) aria-current="page" @endif>{{ $n }}@if ($k === 'owner.bills' && $salah)<em>{{ $salah }}</em>@elseif ($k === 'owner.backups' && $rosak)<em>!</em>@endif</a>@endforeach</nav>
