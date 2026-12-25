@php
    $c = $issue->content;
    $week = $issue->week;
    $end = $week->addDays(6);
    $base = 'https://softwareontheweb.com';
    $link = fn($path, $slot) => $base.$path.'?'.http_build_query(['utm_source'=>'newsletter','utm_medium'=>'email','utm_campaign'=>'weekly_'.$week->format('o_W'),'utm_content'=>$slot]);
    $label = 'display:inline-block;font:700 12px/16px Arial,sans-serif;background:#191919;color:white;border-left:5px solid #f44127;padding:5px 9px;letter-spacing:1px;text-transform:uppercase';
    $section = 'border-top:1px solid #ddd;margin-top:25px;padding-top:23px';
    $remaining = count($c['picks']) - 1;
@endphp
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $c['subject'] }}</title>
<style>
@media only screen and (max-width:440px){.date{display:block!important;float:none!important;margin-bottom:6px}.headline{font-size:29px!important;line-height:33px!important}}
</style></head>
<body style="margin:0;background:#fff">
@if($mode !== 'export')
<div style="display:none;max-height:0;overflow:hidden;mso-hide:all">{{ $c['preheader'] }}</div>
@endif
<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">
<table role="presentation" width="614" cellspacing="0" cellpadding="0" style="width:100%;max-width:614px">
<tr><td style="padding:28px 22px;text-align:left;color:#222;font:16px/25px Arial,sans-serif">
<div style="font:700 18px/21px Arial;letter-spacing:-.6px;border-bottom:2px solid #191919;padding-bottom:16px">
<span class="date" style="float:right;font:13px/21px Arial;color:#616161;letter-spacing:0"><a style="color:#616161;text-decoration:none" href="{{ $link('/week/'.$week->format('o/W'),'leaderboard') }}">Issue {{ sprintf('%02d',$issue->id) }} &nbsp; / &nbsp; {{ $week->format('M j') }}–{{ $end->format($week->isSameMonth($end) ? 'j, Y' : 'M j, Y') }}</a></span>
Software on the Web<span style="color:#ed4027">.</span></div>
<h1 class="headline" style="font:700 34px/38px Arial;letter-spacing:-1.3px;margin:26px 0 20px">{{ $c['heading'] }}</h1>
Hey, Hameem here.
@foreach(preg_split('/\R\s*\R/', $c['intro']) as $paragraph)
<p style="margin:15px 0 0">{{ $paragraph }}</p>
@endforeach
@foreach($c['picks'] as $pick)
@php
    $product = $issue->candidates[$pick['slug']];
    $url = $link('/product/'.$pick['slug'],'pick_'.$loop->iteration.'_'.$pick['slug']);
    $price = $product['price'];
    $hero = $product['image'] ?? '';
@endphp
@if($loop->first)
<div style="{{ $section }}"><strong style="{{ $label }}">Pick of the week</strong></div>
<h2 style="font:700 24px/31px Arial;letter-spacing:-.6px;margin:12px 0"><a href="{{ $url }}" style="color:#c53219;text-decoration:none">{{ $product['name'] }}</a>
<span style="color:#666;font:14px Arial;letter-spacing:0"> · {{ in_array('Free', explode(' / ', $price)) && $price !== 'Free' ? 'Free plan available' : $price }}</span></h2>
@if(Str::startsWith($hero, ['https://','/']))
<a href="{{ $url }}"><img width="570" style="display:block;width:100%;height:auto" src="{{ str_starts_with($hero,'/') ? $base.$hero : $hero }}" alt="{{ $product['name'] }} product preview"></a>
@endif
<p style="margin:15px 0 0">{{ $pick['blurb'] }}</p>
@else
@if($loop->iteration === 2)
<div style="{{ $section }}"><strong style="{{ $label }}">{{ ucfirst(['','one','two','three','four'][$remaining]) }} more {{ Str::plural('find',$remaining) }}</strong></div>
@endif
<p style="margin:15px 0 0"><a href="{{ $url }}" style="color:#202020;font-weight:bold">{{ $product['name'] }}</a>
<span style="color:#666;font:14px Arial">({{ $price === 'One-time Payment' ? 'One-time payment' : $price }})</span><br>{{ $pick['blurb'] }}</p>
@endif
@endforeach
@if(filled($c['comparison'] ?? null))
<div style="{{ $section }}">{{ $c['comparison'] }} <a style="color:#222" href="{{ $link('/alternatives/'.$c['alternative'],'alternatives') }}">Compare {{ $issue->candidates[$c['alternative']]['name'] }} alternatives</a></div>
@endif
@if(filled($c['tip'] ?? null))
<div style="{{ $section }}"><b>Quick tip</b><br>{{ $c['tip'] }}</div>
@endif
<div style="{{ $section }}">{{ $c['closing'] ?? 'What should we feature next? Reply with a tool you use.' }}</div>
<p style="margin:15px 0 0">See you next week,<br>Hameem</p>
<div style="{{ $section }};font:13px/21px Arial;color:#646464">
<a href="{{ $base }}" style="color:#646464;text-decoration:none">Software on the Web</a>
@if($mode === 'export')
 &nbsp;·&nbsp; <a href="@{{UnsubscribeURL}}" style="color:#646464">Unsubscribe</a>
 &nbsp;·&nbsp; <a href="@{{RewardsURL}}" style="color:#646464">Powered by EmailOctopus</a><br>@{{SenderInfo}}
@elseif($mode === 'archive')
 &nbsp;·&nbsp; <a href="{{ route('newsletter.index') }}">Subscribe</a>
@else
 &nbsp;·&nbsp; Preview only
@endif
</div></td></tr></table></td></tr></table></body></html>
