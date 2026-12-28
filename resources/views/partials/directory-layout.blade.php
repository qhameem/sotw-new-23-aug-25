@php
    $nextSlot = \App\Services\LaunchCapacity::calendar()['next'];
    $launch = $nextSlot ? \Carbon\Carbon::parse($nextSlot, 'UTC') : null;
    $launchEnd = $launch?->copy()->addDays(6);
    $launchRange = $launch ? $launch->format('M j').' – '.$launchEnd->format('M j') : 'No open weeks';
    $scheduled = $launch ? \App\Models\Product::readyForScheduledPublication()
        ->where('published_at', '>=', $launch)->where('published_at', '<', $launch->copy()->addWeek())->count() : 0;
    $stats = app(\App\Services\HeaderStatsService::class)->get();
    $rating = app(\App\Services\DomainRatingService::class)->get();
    $compact = fn ($value) => \Illuminate\Support\Number::abbreviate((int) $value, maxPrecision: 1);
    $isProductDetail = ($publicStyleProfile ?? null) === 'product';
@endphp
<div class="weekly-page" @if(!$isProductDetail) data-weekly-feed @endif x-data="{ dark: false }" :data-theme="dark ? 'dark' : 'light'"
    x-init="() => { try { dark = localStorage.getItem('sotw:weekly-theme') === 'dark' } catch {}
        $watch('dark', enabled => { try { localStorage.setItem('sotw:weekly-theme', enabled ? 'dark' : 'light') } catch {} }) }">
    <header class="weekly-header" data-site-top-bar x-data="{ menu: false }" @keydown.escape.window="menu = false" @click.outside="menu = false">
        <div class="weekly-wrap">
            <a href="{{ route('home') }}" aria-label="Software on the Web home"><x-application-logo class="block h-9 w-auto fill-current text-gray-800" /></a>
            <nav id="weekly-nav" :class="{ 'is-open': menu }" aria-label="Main">
                <a href="{{ route('home') }}" @if(!$isProductDetail) aria-current="page" @endif>Discover</a>
                <a href="{{ route('categories.index') }}">Categories</a>
                <a href="{{ route('stats') }}">Statistics</a>
                <a href="{{ route('pricing') }}">Pricing</a>
                <a href="{{ route('articles.index') }}">Blog</a>
                <a class="weekly-mobile" href="{{ route('products.catalog') }}">All products</a>
                <a class="weekly-mobile" href="{{ route('alternatives.index') }}">Alternatives</a>
            </nav>
            <button type="button" class="weekly-search" aria-label="Search software" aria-keyshortcuts="Meta+k Control+k" @click="menu = false; $dispatch('open-search-modal')">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                <span>Search</span><kbd>⌘ K</kbd>
            </button>
            @auth
                @if(auth()->user()->hasRole('admin'))
                    <a class="weekly-pending" href="{{ route('admin.product-approvals.index') }}"
                        aria-label="{{ $pendingApprovalCount }} pending products, {{ $scheduledApprovalCount }} scheduled products" title="Product approvals">
                        <x-phosphor-seal-check class="h-4 w-4" />
                        <span>{{ $pendingApprovalCount }}</span><span class="hidden min-[901px]:inline">Pending</span>
                        <span aria-hidden="true">·</span>
                        <x-phosphor-calendar class="h-4 w-4 min-[901px]:hidden" aria-hidden="true" />
                        <span>{{ $scheduledApprovalCount }}</span><span>Scheduled</span>
                    </a>
                @endif
                <div id="notification-bell-app">
                    <notification-bell :user-id="{{ Auth::id() }}" :is-admin="@json(auth()->user()->hasRole('admin'))"></notification-bell>
                </div>
            @endauth
            <x-user-dropdown>
                @if(auth()->user()?->hasRole('admin'))
                    <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="{{ route('admin.product-approvals.index') }}">
                        {{ \App\Models\Product::readyForScheduledPublication()->count() }} Scheduled
                    </a>
                @endif
            </x-user-dropdown>
            <x-add-product-button class="weekly-submit" :text-only="true" />
            <button class="weekly-mobile" aria-label="Toggle navigation" aria-controls="weekly-nav" :aria-expanded="menu" @click="menu = !menu">
                <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>
        </div>
    </header>
    <div class="weekly-wrap weekly-layout">
        <main>@yield('content')</main>
        <aside aria-label="Related information">
            @if($isProductDetail)
                @yield('product_sidebar')
            @endif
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
            @unless($isProductDetail)
                <section class="weekly-panel">
                    <h2>Trending · last 3 days</h2>
                    @forelse(\App\Support\WeeklyDiscovery::trending() as $tool)
                        <a class="weekly-leader" href="{{ route('products.show', $tool->slug) }}">
                            <span class="truncate">{{ $tool->name }}</span>
                            @include('partials.weekly-change', ['change' => $tool->click_change])
                        </a>
                    @empty
                        <p>No outbound clicks yet.</p>
                    @endforelse
                </section>
                <section class="weekly-panel weekly-news">
                    @include('partials._newsletter-signup-form', ['placement' => 'sidebar', 'weeklySidebar' => true])
                </section>
            @endunless
            <div class="weekly-extras">
                <div class="weekly-partners">
                    @include('partials._sidebar-ads')
                </div>
                @unless($isProductDetail)
                    <x-top-categories />
                    <a href="{{ route('products.catalog') }}">All products →</a>
                @endunless
            </div>
            @if($isProductDetail)
                <div class="product-readiness"><x-launch-readiness-sidebar-link /></div>
                @guest
                    <a class="product-subscribe" href="{{ route('newsletter.index') }}">Subscribe</a>
                @endguest
            @else
                @guest
                    <details class="weekly-panel weekly-about">
                        <summary>About this directory</summary>
                        @include('partials._homepage-about-card', ['headerStats' => $stats])
                    </details>
                @endguest
            @endif
        </aside>
    </div>
    <button type="button" class="weekly-theme" x-cloak @click="dark = !dark"
        x-text="dark ? 'Switch to light mode' : 'Switch to dark mode'"></button>
    <x-footer />
    <div class="weekly-bottom">
        <div>@if($launch)Launch {{ $launchRange }}<p>{{ $scheduled }} scheduled</p>@else{{ $launchRange }}@endif</div>
        <x-add-product-button class="weekly-submit" :text-only="true" />
    </div>
</div>
