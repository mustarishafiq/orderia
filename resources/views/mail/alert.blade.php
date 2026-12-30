<!doctype html>
<html lang="{{ $lang }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light"><title>{{ $title }}</title></head>
<body style="margin:0;background:#e9f4f2;font-family:-apple-system,'Segoe UI',Roboto,Arial,sans-serif;color:#142a2b">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#e9f4f2"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:540px">
<tr><td style="padding:0 4px 14px;font-size:19px;font-weight:700;color:#08665e">{{ config('app.name') }}</td></tr>
<tr><td style="background:#ffffff;border-radius:14px;padding:26px 22px">
<h1 style="margin:0;font-size:23px;line-height:1.3">{{ $title }}</h1>
@if ($facts)
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px">
@foreach (array_chunk($facts['tiles'], 2) as $r)
@unless ($loop->first)<tr><td colspan="3" height="10" style="font-size:0;line-height:10px">&nbsp;</td></tr>@endunless
<tr>@foreach ($r as [$k, $v])@unless ($loop->first)<td width="10"><div style="width:10px"></div></td>@endunless<td width="{{ count($r) === 1 ? '100%' : '48%' }}" @if (count($r) === 1) colspan="3" @endif valign="top" style="background:{{ $loop->parent->first ? '#d9f3ee' : '#fdf1d3' }};border-radius:10px;padding:13px 12px"><div style="font-size:14px;color:#3b5254">{{ $k }}</div><div style="font-size:20px;font-weight:700">{{ $v }}</div></td>@endforeach</tr>
@endforeach
</table>
@endif
@php($satu = count($rows) === 1 && ! $facts ? $rows[0] : null)
@if ($satu)
@if ($satu['text'])<p style="margin:8px 0 0;font-size:16px;line-height:1.5;color:#3b5254">{{ $satu['text'] }}</p>@endif
@elseif ($rows)
@if ($facts)<h2 style="margin:12px 0 0;font-size:17px">{{ __('Needs action') }}</h2>@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:12px">
@foreach ($rows as $x)
<tr><td style="padding:12px 0;border-top:1px solid #dde8e6;font-size:16px;line-height:1.4"><a href="{{ $x['url'] }}" style="color:{{ $x['tone'] === 'me' ? '#a82a1e' : '#142a2b' }};font-weight:700;text-decoration:none">{{ $x['title'] }}</a>@if ($x['text'])<br><span style="font-size:14px;color:#4f6568">{{ $x['text'] }}</span>@endif</td></tr>
@endforeach
</table>
@elseif ($facts)
<p style="margin:8px 0 0;font-size:16px;line-height:1.5">{{ __('Nothing needs your attention.') }}</p>
@endif
<p style="margin:20px 0 0"><a href="{{ $satu['url'] ?? route('home') }}" style="display:inline-block;background:#0a7d72;color:#ffffff;text-decoration:none;font-size:16px;font-weight:700;padding:13px 22px;border-radius:10px">{{ __('Open :app', ['app' => config('app.name')]) }}</a></p>
</td></tr>
<tr><td style="padding:16px 4px;font-size:13px;line-height:1.5;color:#4f6568">{{ __('You asked for these emails about :shop.', ['shop' => $u->team->name]) }} <a href="{{ route('alerts.settings') }}" style="color:#08665e">{{ __('Change or stop them') }}</a></td></tr>
</table></td></tr></table>
</body></html>
