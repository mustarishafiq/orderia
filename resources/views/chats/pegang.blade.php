{{-- Amaran di atas ruang menulis bila orang lain sedang urus atau membuka chat yang sama. --}}
@php
    $lain = $chat->user_id && $chat->user_id !== auth()->id() && $staff->has($chat->user_id) ? $staff[$chat->user_id] : null;
    $sini = $here->map(fn ($u) => Str::before($u->name, ' '))->values();
    $u = $lain ?? $here->first();
@endphp
<div data-ch-pegang>
@if ($u)
<div class="ch-pg"><x-muka :u="$u" s="28" /><p>{{ $lain ? ($here->has($lain->id) ? __(':n handles this chat and has it open now.', ['n' => Str::before($lain->name, ' ')]) : __(':n handles this chat.', ['n' => Str::before($lain->name, ' ')])) : trans_choice(':n has this chat open now.|:n have this chat open now.', $sini->count(), ['n' => $sini->join(', ', ' '.__('and').' ')]) }}</p>
    @if ($lain)<form method="post" action="{{ route('chats.hold', $chat) }}" data-ch-hantar>@csrf<input type="hidden" name="user" value="{{ auth()->id() }}"><button class="bt"><x-ico n="orang" />{{ __('Take over') }}</button></form>@endif</div>
@endif
</div>
