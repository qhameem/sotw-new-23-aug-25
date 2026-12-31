@php $c = $issue->content; @endphp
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
@include('newsletter.body')
</body></html>
