@extends('layouts.app', ['blankPageTemplate' => true])
@section('title', $issue->content['subject'])
@section('content')
<div class="mx-auto grid max-w-5xl gap-6 md:grid-cols-3">
    <article class="min-w-0 break-words md:col-span-2">
        @include('newsletter.body', ['mode' => 'archive'])
    </article>
    <aside>
        @include('partials._newsletter-signup-form', ['placement' => 'newsletter_issue'])
    </aside>
</div>
@endsection
