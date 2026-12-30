<x-layout :title="$title" at="activity" :back="$back">
<section class="kd ak-h">
    <div class="ak-k"><x-muka :u="$u" s="48" /><div><h2>{{ $u->name }}</h2><p class="kelabu">{{ tarikh($hour) }}, {{ __(':a to :b', ['a' => $hour->format('H:i'), 'b' => $hour->copy()->addMinutes(59)->format('H:i')]) }}</p></div><strong>{{ number_format($rows->total()) }}</strong></div>
    <ol class="ak-l">@foreach ($rows as $x)<li><time>{{ $x->created_at->format('H:i') }}</time><div><x-log-isi :x="$x" :src="$src" /></div></li>@endforeach</ol>
    {{ $rows->links('pager') }}
</section>
</x-layout>
