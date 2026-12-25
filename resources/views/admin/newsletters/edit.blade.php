@extends('layouts.admin')
@section('header-title','Newsletter studio')
@section('content')
@php
    $c=$issue->content;
    $action=fn($name)=>route('admin.newsletters.'.$name,$issue);
@endphp
<div class="nl" x-data="{mobile:false, dirty:@js(old('revision') !== null), options:@js($issue->candidates)}">
@include('admin.newsletters.styles')
<div class="card row spread">
<div><a href="{{ route('admin.newsletters.index') }}" class="link">&larr; All issues</a>
<h2 style="margin-top:9px">{{ $issue->week->format('M j') }} – {{ $issue->week->addDays(6)->format('M j, Y') }}</h2>
<p>{{ count($issue->candidates) }} launches · {{ $issue->campaignName() }}</p></div>
<div class="row"><span class="pill">{{ $issue->status() }}</span><a class="btn" href="{{ $action('preview') }}" target="_blank">Open saved preview &nearr;</a></div>
</div>
<div class="split">
<div>
@if(!$issue->sent_at)
<form action="{{ $action('update') }}" method="post" @input="dirty=true" @change="dirty=true">
@csrf @method('PUT')
<input type="hidden" name="revision" value="{{ $issue->revision }}">
<div class="card"><h2>Inbox & introduction</h2>
@foreach(['subject'=>'Subject line','preheader'=>'Preview text','heading'=>'Headline','intro'=>'Opening note'] as $key=>$label)
<label>{{ $label }}
@if($key==='intro')
<textarea required name="intro" rows="4">{{ old('intro',$c['intro']) }}</textarea>
@else
<input required name="{{ $key }}" value="{{ old($key,$c[$key]) }}">
@endif
</label>
@endforeach
</div>
<div class="card"><h2>Weekly picks</h2><p>Choose a replacement to load its original description. The first pick is featured.</p>
@foreach($c['picks'] as $i=>$pick)
<div class="rule">
<label>0{{ $i+1 }} · {{ $i===0?'Tool of the week':'Discovery' }}
<select name="picks[{{ $i }}][slug]" @change="document.getElementById('copy-{{ $i }}').value=options[$event.target.value].blurb">
@foreach($issue->candidates as $slug=>$item)
<option value="{{ $slug }}" @selected(old("picks.$i.slug",$pick['slug'])==$slug)>{{ $item['name'] }} · {{ $item['price'] }}</option>
@endforeach
</select></label>
<textarea id="copy-{{ $i }}" aria-label="Description for pick {{ $i+1 }}" name="picks[{{ $i }}][blurb]" rows="4" required>{{ old("picks.$i.blurb",$pick['blurb']) }}</textarea>
</div>
@endforeach
</div>
<div class="card"><h2>Closing note</h2>
<label>Reply prompt<textarea name="closing" required rows="3">{{ old('closing',$c['closing'] ?? 'What should we feature next? Reply with a tool you use.') }}</textarea></label>
<h2>Optional extras</h2>
<label>Compare alternatives to<select name="alternative">
@foreach($issue->candidates as $slug=>$item)
<option value="{{ $slug }}" @selected(old('alternative',$c['alternative'])==$slug)>{{ $item['name'] }}</option>
@endforeach
</select></label>
<label>Comparison<textarea name="comparison" rows="4">{{ old('comparison',$c['comparison'] ?? '') }}</textarea></label>
<label>Quick tip<textarea name="tip" rows="3">{{ old('tip',$c['tip'] ?? '') }}</textarea></label>
</div>
<div class="row save"><button class="btn primary">Save & refresh preview</button><small x-show="dirty" x-cloak>Unsaved edits</small>
@if($issue->approved_at)<small>Saving resets approval.</small>@endif</div>
</form>
@endif
@include('admin.newsletters.delivery')
</div>
<div class="proof card" id="preview">
<div class="row spread"><h2>Saved preview</h2><div class="row">
<button class="btn" :class="!mobile && 'primary'" @click="mobile=false">Desktop</button>
<button class="btn" :class="mobile && 'primary'" @click="mobile=true">Mobile</button>
</div></div>
<p>{{ $c['subject'] }}</p><small>{{ $c['preheader'] }}</small>
<iframe title="Newsletter proof" sandbox="allow-popups allow-popups-to-escape-sandbox" :style="{width:mobile?'375px':'100%'}" src="{{ $action('preview') }}?v={{ $issue->revision }}"></iframe>
</div>
</div></div>
@endsection
