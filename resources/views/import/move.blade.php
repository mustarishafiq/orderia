@php
    $langkah = [
        'products' => ['kotak', 'kc', __('Products'), __('Names, SKUs, prices and the stock you have now.'), route('products'), trans_choice(':n product|:n products', $n['products'], ['n' => number_format($n['products'])])],
        'customers' => ['orang', 'kb', __('Customers'), __('Phone numbers and addresses, so a returning buyer is recognised.'), route('customers'), trans_choice(':n customer|:n customers', $n['customers'], ['n' => number_format($n['customers'])])],
        'past' => ['sejarah', 'ka', __('Old orders'), __('What each customer bought before, and how much they spent.'), route('past'), trans_choice(':n old order|:n old orders', $n['past'], ['n' => number_format($n['past'])])],
    ];
    $kini = collect($langkah)->keys()->first(fn ($k) => ! isset($last[$k]) && ! ($k === 'products' && $n['products']));
@endphp
<x-layout :title="__('Move to Orderia')" at="settings" :back="route('settings')">
<section class="kd bk-a"><i><x-ico n="naik" s="28" /></i><div><h2>{{ __('Bring your data with you') }}</h2><p>{{ __('Export each list from the system you use now, then upload it here. You check everything before it is saved.') }}</p></div></section>
<div class="gm">
    <section class="kd mv-l">@foreach ($langkah as $k => [$i, $w, $t, $d, $u, $b])@php($siap = isset($last[$k]))
        <article @class(['mv-ok' => $siap])><i class="ikon-g {{ $siap ? 'w-hi' : $w }}"><x-ico :n="$siap ? 'ok' : $i" s="22" :w="$siap ? 2.8 : 2" /></i>
            <div><h3>{{ $t }}</h3><p>{{ $d }}</p>@if ($n[$k])<a class="ln" href="{{ $u }}">{{ $b }}<x-ico n="kanan" s="15" /></a>@endif</div>
            <a @class(['bt', 'h' => $k === $kini]) href="{{ route('import', ['kind' => $k]) }}"><x-ico n="naik" /><span>{{ $siap ? __('Another file') : __('Upload') }}</span></a></article>@endforeach</section>
    <section class="kd mv-t"><h2>{{ __('Good to know') }}</h2><ul>
        <li><i class="ikon-g w-hi"><x-ico n="perisai" s="20" /></i><div><strong>{{ __('Old orders are kept apart') }}</strong><span>{{ __('They do not change your stock, COD money, commission, e-Invoices or plan limit.') }}</span></div></li>
        <li><i class="ikon-g w-ku"><x-ico n="lori" s="20" /></i><div><strong>{{ __('Orders not sent yet') }}</strong><span>{{ __('Add them as normal orders so they can be packed.') }}</span><a class="ln" href="{{ route('import') }}">{{ __('Import orders') }}</a></div></li>
        <li><i class="ikon-g w-kl"><x-ico n="pulang" s="20" /></i><div><strong>{{ __('Wrong file?') }}</strong><span>{{ __('Customers and old orders can be taken out again from the import page.') }}</span></div></li>
    </ul></section>
</div>
</x-layout>
