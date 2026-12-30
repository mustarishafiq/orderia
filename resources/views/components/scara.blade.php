{{-- Cara hantar dan cara bayar yang kedai terima. --}}
@props(['f'])
<ul class="sf-y">@if ($f->deliver)<li><x-ico n="lori" s="18" />{{ __('Delivery') }}</li>@endif @if ($f->pickup)<li><x-ico n="kedai" s="18" />{{ __('Self pickup') }}</li>@endif @if ($f->cod)<li><x-ico n="duit" s="18" />{{ __('COD') }}</li>@endif @if (in_array('online', $f->pays(), true))<li><x-ico n="kad" s="18" />{{ __('Online payment') }}</li>@endif @if (in_array('bank', $f->pays(), true))<li><x-ico n="bank" s="18" />{{ __('Bank transfer') }}</li>@endif</ul>
