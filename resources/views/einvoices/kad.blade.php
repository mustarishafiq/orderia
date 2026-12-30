{{-- Kad e-Invois dalam halaman order dan pulangan. --}}
@if ($ei && ($ei->docs->isNotEmpty() || $ei->can || $ei->loose->isNotEmpty()))
<section class="kd akhir"><h2>{{ __('e-Invoice') }}</h2>
    @if ($ei->docs->isNotEmpty())<div class="ei-b">@foreach ($ei->docs as $i)<a href="{{ route('einvoices.show', $i) }}"><span><strong>{{ $i->kindName() }}</strong><small>{{ $i->kind === 'group' ? $i->monthName() : $i->number }}</small></span><span class="st {{ $i->tone() }}">{{ $i->statusName() }}</span><x-ico n="kanan" s="16" /></a>@endforeach</div>@endif
    @if ($ei->loose->isNotEmpty())
    <p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ $ei->loose->contains(fn ($x) => ! $x->ret) ? __('The order did not go through, but its e-Invoice still stands.') : __(':rm was refunded after the e-Invoice. LHDN needs a refund note.', ['rm' => rm($ei->loose->sum('rm'))]) }}</span></p>
    @if ($ei->sah)<form method="post" action="{{ route('einvoices.settle') }}">@csrf<button class="bt h penuh" name="order" value="{{ $o->id }}"><x-ico :n="$ei->batal ? 'silang' : 'pulang'" />{{ $ei->batal ? __('Cancel e-Invoice') : ($ei->loose->contains(fn ($x) => $x->ret) || $o->paid_at ? __('Create refund note') : __('Create credit note')) }}</button></form>@else<p class="kelabu">{{ __('Wait until LHDN has finished checking the first e-Invoice.') }}</p>@endif
    @elseif ($ei->can)
    <div class="ei-ada"><p class="kelabu">{{ $ei->big ? __('This sale is over RM10,000, so it needs its own e-Invoice.') : __('Only needed if the buyer asks. Otherwise it goes into the monthly e-Invoice.') }}</p>
    <a class="bt {{ $ei->big ? 'h' : '' }}" href="{{ route('einvoices.create', $o) }}"><x-ico n="invois" />{{ __('Create for buyer') }}</a></div>
    @endif
</section>
@endif
