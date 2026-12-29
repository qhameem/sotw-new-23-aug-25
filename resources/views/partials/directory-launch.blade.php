@php
    $launch = $nextDirectoryLaunch ? \Carbon\Carbon::parse($nextDirectoryLaunch, 'UTC') : null;
    $launchEnd = $launch?->copy()->addDays(6);
    $launchRange = $launch ? $launch->format('M j').' – '.$launchEnd->format('M j') : 'No open weeks';
@endphp
@if($compactLaunch ?? false)
    @php
        $scheduled = $launch ? \App\Models\Product::readyForScheduledPublication()
            ->where('published_at', '>=', $launch)->where('published_at', '<', $launch->copy()->addWeek())->count() : 0;
    @endphp
    <div class="weekly-bottom">
        <div>@if($launch)Launch {{ $launchRange }}<p>{{ $scheduled }} scheduled</p>@else{{ $launchRange }}@endif</div>
        <x-add-product-button class="weekly-submit" :text-only="true" />
    </div>
@else
<section class="weekly-panel weekly-launch">
    <h2>Launch your product free</h2>
    <p class="weekly-launch-label">Next open slot</p>
    <strong>{{ $launchRange }}</strong>
    @if($launch)
        <p>{{ $launch->year }}@if($launch->year !== $launchEnd->year)–{{ $launchEnd->year }}@endif · 7 days</p>
    @endif
    <ol>
        <li>Enter your product URL and details.</li>
        <li>Add our badge to your website for a free launch.</li>
        <li>Submit your product for review.</li>
    </ol>
    <x-add-product-button class="weekly-submit" :text-only="true" />
    @php($checkerSlug = app(\App\Support\ToolSettings::class)->slug(\App\Support\ToolSettings::LAUNCH_READINESS_KEY))
    <p class="weekly-check">Submission includes a free <a href="{{ route('launch-readiness.index', ['toolSlug' => $checkerSlug]) }}">launch readiness check</a>.</p>
    @if(request()->routeIs('home'))
        <a class="weekly-rankings" href="{{ route('about') }}#how-rankings-work">How rankings work</a>
    @endif
</section>
@endif
