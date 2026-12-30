{{-- Jalur langganan di atas halaman. Hanya keluar bila kedai perlu buat sesuatu. --}}
@props(['at' => null])
@php
    use App\Support\Sub;
    $s = Sub::here();
    $admin = Gate::check('admin');
    $lebih = $admin && $at === 'home' && $s->plan?->orders !== null && ($n = Sub::used(auth()->user()->team)['orders']) > $s->plan->orders ? $n : 0;
    $k = in_array($at, ['billing', 'owner'], true) ? null : match (true) {
        $s->locked() && auth()->user()->operator => null,
        $s->locked() => ['m', 'mata', __('Read only'), $admin ? __('Your plan has ended. Everything is still here, but nothing new can be added.') : __('The plan for this shop has ended. Ask your shop admin to renew it.')],
        ! $admin => null,
        $s->state === 'grace' => ['m', 'amaran', __('Your plan has ended'), __('Everything still works until :d. Pay before then so orders keep coming in.', ['d' => tarikh(Sub::last($s->lock))])],
        $s->state === 'trial' && $s->days() <= 5 => ['b', 'jam', trans_choice(':n day of free trial left|:n days of free trial left', $s->days(), ['n' => $s->days()]), __('Choose a plan now and the days you have left are kept.')],
        $s->state === 'active' && $s->days() <= 5 => ['b', 'jam', trans_choice('Your plan ends in :n day|Your plan ends in :n days', $s->days(), ['n' => $s->days()]), __('Nothing is charged by itself. Renew when you are ready.')],
        $lebih > 0 => ['b', 'stok', __('You are over the :p plan', ['p' => $s->plan->name]), __(':n orders in the last 30 days, the plan covers :m. Orders still come in as usual.', ['n' => number_format($lebih), 'm' => number_format($s->plan->orders)])],
        default => null,
    };
@endphp
@if ($k)<section @class(['la-j', 'la-m' => $k[0] === 'm'])><i><x-ico :n="$k[1]" s="21" /></i><div><strong>{{ $k[2] }}</strong><span>{{ $k[3] }}</span></div>@if ($admin)<a @class(['bt', 'h' => $k[0] === 'm']) href="{{ route('billing') }}"><x-ico n="mahkota" />{{ $s->state === 'active' && ! $lebih ? __('Renew') : __('See plans') }}</a>@endif</section>@endif
