@extends('layouts.admin')
@section('header-title','Newsletters')
@section('content')
<div class="nl">
@include('admin.newsletters.styles')
<div class="card row spread">
<div><h2>Software on the Web Weekly</h2><p>Monday drafts use the previous week’s organic rankings. Nothing sends automatically.</p></div>
<a class="link" href="{{ route('newsletter.archive') }}">Public archive &rarr;</a>
</div>
<form class="card" method="post" action="{{ route('admin.newsletters.store') }}">
@csrf
<h2>Prepare an issue</h2>
<p>Choose any date in a completed week. Existing drafts will reopen with your edits.</p>
<div class="row" style="margin-top:12px">
<input type="date" required aria-label="Launch week" name="week" max="{{ now()->startOfWeek(1)->subDay()->toDateString() }}" value="{{ old('week',now()->startOfWeek(1)->subWeek()->toDateString()) }}">
<button class="btn primary">Generate or open draft</button>
</div>
</form>
<div class="card"><h2>Issues</h2>
@forelse($issues as $issue)
<div class="row spread rule">
<div><small>{{ $issue->week->format('M j') }} – {{ $issue->week->addDays(6)->format('M j, Y') }}</small>
<h2><a href="{{ route('admin.newsletters.edit',$issue) }}">{{ $issue->content['subject'] }}</a></h2>
@if($issue->report)<p>{{ $issue->report['summary']['sent'] }} sent · {{ $issue->report['summary']['clicked']['unique'] ?? 0 }} readers clicked</p>@endif</div>
<div class="row"><span class="pill">{{ $issue->status() }}</span><a class="btn" href="{{ route('admin.newsletters.edit',$issue) }}">Open issue &rarr;</a></div>
</div>
@empty
<p>No issues yet. Generate the first draft above.</p>
@endforelse
{{ $issues->links() }}
</div></div>
@endsection
