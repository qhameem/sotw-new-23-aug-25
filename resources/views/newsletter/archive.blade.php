@extends('layouts.app', ['blankPageTemplate' => true])
@section('title','Weekly newsletter archive')
@section('content')
<div class="mx-auto max-w-5xl">
    <h1 class="text-2xl font-bold">Software on the Web Weekly</h1>
    <div class="grid gap-6 md:grid-cols-3">
        <aside class="md:col-start-3 md:row-start-1">
            @include('partials._newsletter-signup-form', ['placement' => 'newsletter_archive'])
        </aside>
        <div class="min-w-0 md:col-span-2 md:row-start-1">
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
    </div>
</div>
@endsection
