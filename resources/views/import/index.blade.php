<x-layout :title="__('Import from Excel')" :at="$kind === 'past' ? 'customers' : $kind" :back="route($kind)">
<div class="gm">
    <div class="gl">
        <section class="kd jadual-kd">
            @if (count($kinds) > 1)<nav class="tabs" aria-label="{{ __('What to import') }}">@foreach ($kinds as $k => $t)<a href="{{ route('import', ['kind' => $k]) }}" @if ($kind === $k) aria-current="page" @endif>{{ $t }}</a>@endforeach</nav>@endif
            <form method="post" action="{{ route('import.store') }}" enctype="multipart/form-data" class="muat" data-muat>@csrf<input type="hidden" name="kind" value="{{ $kind }}">
                <label class="lepas"><i><x-ico n="naik" s="28" /></i><strong data-muat-t data-sibuk="{{ __('Checking the file') }}">{{ __('Choose an Excel file') }}</strong><span class="kelabu">{{ match ($kind) {
                    'products' => __('or drop it here. .xlsx or .csv, up to :n products.', ['n' => number_format($max)]),
                    'orders' => __('or drop it here. .xlsx or .csv, up to :n orders.', ['n' => number_format($max)]),
                    default => __('or drop it here. .xlsx or .csv, up to :n rows.', ['n' => number_format($max)]),
                } }}</span><input type="file" name="file" required accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"></label>
                <noscript><button class="bt h"><x-ico n="naik" />{{ __('Upload') }}</button></noscript>
                <p class="kelabu">{{ __('Nothing is saved yet. You check the result first.') }}</p>
            </form>
            <div class="templat"><div><strong>{{ __('Need a file to start from?') }}</strong><span class="kelabu">{{ match ($kind) {
                'products' => __('Fill in the empty file, or edit your products in Excel and upload them again.'),
                'past' => __('The file from your old system works too, also from Shopify, WooCommerce or a marketplace.'),
                default => __('Your own file works too. Orderia matches the columns by name.'),
            } }}</span></div>
                <div class="tindak"><a class="bt" href="{{ route('import.template', $kind) }}"><x-ico n="turun" />{{ __('Empty template') }}</a>@if ($kind === 'products')<a class="bt" href="{{ route('import.template', [$kind, 'full' => 1]) }}"><x-ico n="kotak" />{{ __('My products') }}</a>@endif</div></div>
        </section>
        @if ($kind === 'past')<section class="kd mv-n"><i class="ikon-g w-hi"><x-ico n="perisai" s="21" /></i><div><strong>{{ __('Old orders are kept apart') }}</strong><p>{{ __('They show on each customer and in Old orders. They do not change your stock, COD money, commission, e-Invoices or plan limit.') }}</p></div></section>@endif
        <section class="kd jadual-kd"><div class="kh"><h2>{{ __('Columns you can use') }}</h2><span class="kelabu">{{ __('Any order is fine') }}</span></div>
            <dl class="lajur">@foreach ($fields as [$n, $must, , , $t])<div><dt>{{ $n }}@if ($must)<span class="st b-low">{{ __('Required') }}</span>@endif</dt>@if ($t)<dd>{{ $t }}</dd>@elseif ($kind === 'orders')<dd>{{ __('For the shipping label.') }}</dd>@endif</div>@endforeach</dl></section>
    </div>
    <section class="kd ringkas"><h2>{{ __('Recent imports') }}</h2>
        @forelse ($past as $x)
        <a class="pr sejarah" href="{{ route('import.show', $x) }}"><i class="k{{ $x->mark()[1] }}"><x-ico :n="$x->mark()[0]" /></i><div><strong>{{ $x->name }}</strong><span class="kelabu">{{ $x->undone_at ? __('Undone') : ($x->status === 'done' ? __(':a saved, :b problems', ['a' => number_format($x->added + $x->changed), 'b' => number_format($x->bad)]) : __('Not imported yet')) }}</span><span class="kelabu">{{ bila($x->created_at) }}{{ $x->user ? ', '.$x->user->name : '' }}</span></div><x-ico n="kanan" /></a>
        @empty<div class="kosong"><x-ico n="jam" s="34" /><strong>{{ __('No imports yet.') }}</strong><p>{{ __('Files you upload are listed here.') }}</p></div>@endforelse
    </section>
</div>
</x-layout>
