@extends('layouts.app')
@section('title','Weekly newsletter archive')
@section('content')
<div class="mx-auto max-w-2xl p-6">
<h1 class="text-2xl font-bold">Software on the Web Weekly</h1>
<a href="{{ route('newsletter.index') }}" class="text-primary-600 underline">Subscribe to weekly picks</a>
@forelse($issues as $issue)
<a class="block border-b py-6" href="{{ route('newsletter.published',$issue->week->toDateString()) }}">
<small>{{ $issue->sent_at->format('M j, Y') }}</small>
<h2 class="text-lg font-semibold">{{ $issue->content['subject'] }}</h2>{{ $issue->content['preheader'] }}
</a>
@empty
<p class="py-6">The first issue will appear here after it’s sent.</p>
@endforelse
{{ $issues->links() }}
</div>
@endsection
