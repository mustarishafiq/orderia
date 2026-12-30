@php($o = $m->order)
<!doctype html>
<html lang="{{ $lang }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light"><title>{{ $title }}</title></head>
<body style="margin:0;background:#e9f4f2;font-family:-apple-system,'Segoe UI',Roboto,Arial,sans-serif;color:#142a2b">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e9f4f2"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:540px">
<tr><td style="padding:0 4px 14px;font-size:19px;font-weight:700;color:#08665e">{{ $team->name }}</td></tr>
<tr><td style="background:#ffffff;border-radius:14px;padding:26px 22px">
<h1 style="margin:0 0 14px;font-size:23px;line-height:1.3">{{ $title }}</h1>
<p style="margin:0;font-size:16px;line-height:1.6">{!! nl2br(e($go ? preg_replace('/^.*'.preg_quote($go[1], '/').'\R?/m', '', $text) : $text)) !!}</p>
@if ($go)<p style="margin:22px 0 0"><a href="{{ $go[1] }}" style="display:inline-block;background:#0a7d72;color:#ffffff;text-decoration:none;font-size:16px;font-weight:700;padding:13px 22px;border-radius:10px">{{ $go[0] }}</a></p>@endif
@if ($o && in_array($m->kind, ['received', 'paid'], true))
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px;font-size:15px;line-height:1.45">
@foreach ($o->items as $i)<tr><td style="padding:11px 0;border-top:1px solid #dfe9e8">{{ $i->qty }} x {{ trim("$i->name $i->variant") }}</td><td align="right" style="padding:11px 0;border-top:1px solid #dfe9e8;white-space:nowrap">{{ rm($i->qty * $i->price) }}</td></tr>
@endforeach
@if ($o->shipping)<tr><td style="padding:11px 0;border-top:1px solid #dfe9e8">{{ __('Shipping') }}</td><td align="right" style="padding:11px 0;border-top:1px solid #dfe9e8">{{ rm($o->shipping) }}</td></tr>@endif
@if ($o->discount)<tr><td style="padding:11px 0;border-top:1px solid #dfe9e8">{{ __('Discount') }}</td><td align="right" style="padding:11px 0;border-top:1px solid #dfe9e8">{{ rm(-$o->discount) }}</td></tr>@endif
<tr><td style="padding:13px 0 0;border-top:2px solid #142a2b;font-weight:700">{{ __('Total') }}</td><td align="right" style="padding:13px 0 0;border-top:2px solid #142a2b;font-weight:700">{{ rm($o->total) }}</td></tr>
</table>
@endif
</td></tr>
<tr><td style="padding:16px 4px;font-size:13px;line-height:1.5;color:#4f6568">{{ __('You got this email because you ordered from :shop.', ['shop' => $team->name]) }}@if ($team->phone) {{ __('Phone: :n', ['n' => nomborTelefon($team->phone)]) }}@endif</td></tr>
</table></td></tr></table>
</body></html>
