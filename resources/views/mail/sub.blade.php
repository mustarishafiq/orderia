<!doctype html>
<html lang="{{ $lang }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light"><title>{{ $title }}</title></head>
<body style="margin:0;background:#e9f4f2;font-family:-apple-system,'Segoe UI',Roboto,Arial,sans-serif;color:#142a2b">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e9f4f2"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:540px">
<tr><td style="padding:0 4px 14px;font-size:19px;font-weight:700;color:#08665e">{{ config('app.name') }}</td></tr>
<tr><td style="background:#ffffff;border-radius:14px;padding:26px 22px">
<h1 style="margin:0 0 14px;font-size:23px;line-height:1.3">{{ $title }}</h1>
<p style="margin:0;font-size:16px;line-height:1.6">{{ __('Hi :u', ['u' => $u->name]) }}.<br>{{ $text }}</p>
<p style="margin:22px 0 0"><a href="{{ $go[1] }}" style="display:inline-block;background:#0a7d72;color:#ffffff;text-decoration:none;font-size:16px;font-weight:700;padding:13px 22px;border-radius:10px">{{ $go[0] }}</a></p>
</td></tr>
<tr><td style="padding:16px 4px;font-size:13px;line-height:1.5;color:#4f6568">{{ __('You got this email because you are an admin of :shop.', ['shop' => $team->name]) }} {{ $p->title() }}@if ($p->phone), {{ nomborTelefon($p->phone) }}@endif</td></tr>
</table></td></tr></table>
</body></html>
