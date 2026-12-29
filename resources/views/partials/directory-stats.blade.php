@php
    $stats = $stats ?? app(\App\Services\HeaderStatsService::class)->get();
    $rating = app(\App\Services\DomainRatingService::class)->get();
    $compact = fn ($value) => \Illuminate\Support\Number::abbreviate((int) $value, maxPrecision: 1);
@endphp
<section class="weekly-panel weekly-stats" aria-label="Site statistics">
    @if($rating !== null)
        @php($score = (int) round($rating))
        <div class="weekly-rating">
            <strong>
                <svg viewBox="0 0 66 66" width="46" height="46" fill="none" stroke-width="3" aria-hidden="true">
                    <circle cx="33" cy="33" r="29" stroke="var(--weekly-line)" />
                    @if($score > 0)
                        <circle cx="33" cy="33" r="29" stroke="currentColor" stroke-linecap="round"
                            pathLength="100" stroke-dasharray="{{ $score }} 100" transform="rotate(-90 33 33)" />
                    @endif
                </svg>
                <span>{{ $score }}</span><span class="sr-only"> out of 100</span>
            </strong>
            <span><span class="weekly-rating-label">Domain Rating</span> by <a href="https://ahrefs.com/" target="_blank" rel="nofollow noopener">Ahrefs</a></span>
        </div>
    @endif
    <a class="weekly-totals" href="{{ route('stats') }}">
        <span><b>{{ $compact($stats['submitted_products']) }}</b> products</span>
        <span><b>{{ $compact($stats['product_clicks']) }}</b> clicks</span>
    </a>
    <p>Read {{ $compact($stats['ai_bot_requests']) }} times by {{ $stats['ai_systems'] }} AI systems</p>
    <div class="weekly-ai-tools" role="group" aria-label="Examples of AI tools">
        @foreach(['chatgpt' => 'ChatGPT', 'claude' => 'Claude', 'gemini' => 'Gemini', 'perplexity' => 'Perplexity', 'grok' => 'Grok'] as $icon => $name)
            <span tabindex="0">
                <img src="{{ asset('images/ai/'.$icon.'.svg') }}" width="18" height="18" alt="{{ $name }}">
                <span aria-hidden="true">{{ $name }}</span>
            </span>
        @endforeach
    </div>
</section>
