@extends('layouts.app', ['mainContentMaxWidth' => 'max-w-4xl', 'containerMaxWidth' => 'max-w-[96rem]', 'headerPadding' => 'px-4 md:pt-4'])

@php
    $isWeeklyListing = request()->routeIs('home', 'products.byWeek');
    $taxonomyRoutes = [
        'categories.show', 'categories.show.page',
        'use-cases.show', 'use-cases.show.page',
        'best-for.show', 'best-for.show.page',
        'platforms.show', 'platforms.show.page',
    ];
@endphp

@if(request()->routeIs('home', 'products.byWeek', ...$taxonomyRoutes))
    @section('left_sidebar_content')
        @include('products.partials._browse')
    @endsection
@endif

@if (!request()->routeIs('home'))
    @section('title', $meta_title ?? $pageTitle ?? 'Software on the Web')
@endif

@section('meta_description', request()->routeIs('home') ? 'Find new SaaS tools every week. Browse curated picks across AI, productivity, developer tools, and design software on Software on the Web.' : ($metaDescription ?? $meta_description ?? ''))

@if (empty($isCategoryPage))
    @section('header-title')
        {{ request()->routeIs('home') ? 'Software on the Web' : ($title ?? '') }}
    @endsection
@endif

@if($isWeeklyListing)
    @section('hide_desktop_page_header', '1')
@endif

@section('before_header_title')
    @guest
        @if(request()->routeIs('products.byMonth', 'products.byYear'))
            <x-site-intro-card class="hidden md:block" />
        @endif
    @endguest
@endsection

@section('canonical')
    @php
        $paginatedCanonicalUrl = null;

        if (isset($regularProducts) && $regularProducts instanceof \Illuminate\Pagination\LengthAwarePaginator && $regularProducts->currentPage() > 1) {
            $paginatedCanonicalUrl = $regularProducts->url($regularProducts->currentPage());
        }
    @endphp

    @if (Route::currentRouteName() == 'home')
        <link rel="canonical" href="{{ url('/') }}" />
    @elseif (Route::currentRouteName() == 'products.byWeek')
        <link rel="canonical" href="{{ url()->current() }}" />
    @elseif (Route::currentRouteName() == 'products.byDate')
        <link rel="canonical" href="{{ url()->current() }}" />
    @elseif (Route::currentRouteName() == 'products.byMonth')
        <link rel="canonical" href="{{ $paginatedCanonicalUrl ?: route('products.byMonth', ['year' => request()->route('year'), 'month' => request()->route('month')]) }}" />
    @elseif (Route::currentRouteName() == 'products.byYear')
        <link rel="canonical" href="{{ $paginatedCanonicalUrl ?: route('products.byYear', ['year' => request()->route('year')]) }}" />
    @elseif (in_array(Route::currentRouteName(), $taxonomyRoutes, true))
        <link rel="canonical" href="{{ $categoryCanonicalUrl ?? url()->current() }}" />
    @endif

    @if (!empty($categoryPagination))
        @if (!empty($categoryPagination['previous_url']))
            <link rel="prev" href="{{ $categoryPagination['previous_url'] }}">
        @endif
        @if (!empty($categoryPagination['next_url']))
            <link rel="next" href="{{ $categoryPagination['next_url'] }}">
        @endif
    @elseif (isset($regularProducts) && $regularProducts instanceof \Illuminate\Contracts\Pagination\Paginator)
        @if ($regularProducts->previousPageUrl())
            <link rel="prev" href="{{ $regularProducts->previousPageUrl() }}">
        @endif
        @if ($regularProducts->nextPageUrl())
            <link rel="next" href="{{ $regularProducts->nextPageUrl() }}">
        @endif
    @endif
@endsection

@section('preloads')
    @if(!isset($isFuture) || !$isFuture)
        @include('partials.product_logo_preloads', [
            'products' => \App\Support\ProductLogo::productListItems(
                $regularProducts ?? collect(),
                $promotedProducts ?? collect()
            ),
        ])
    @endif
@endsection


@if((isset($isFuture) && $isFuture) || !empty($shouldNoindexArchive) || !empty($shouldNoindexTaxonomy))
    @section('robots', 'noindex, follow')
@endif

@section('content')
    {{-- Homepage hero disabled. Restore this block to reinstate it.
    @if(request()->routeIs('home'))
        <x-home-hero />
    @endif
    --}}

    @if(request()->routeIs('home', 'products.byWeek', ...$taxonomyRoutes))
    <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 md:justify-start xl:hidden" x-data="{ filtersOpen: false }">
        <a href="{{ route('home') }}" wire:navigate.hover class="min-w-0 md:hidden" aria-label="{{ config('app.name', 'Software on the Web') }} home">
            <x-application-logo class="block h-9 w-auto max-w-full object-contain object-left fill-current text-gray-800" />
        </a>
        <button type="button" @click="filtersOpen = true"
            class="inline-flex shrink-0 items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-800 shadow-sm">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 5h18M6 12h12M10 19h4" />
            </svg>
            Browse
        </button>

        <div x-show="filtersOpen" x-cloak class="fixed inset-0 z-[100] bg-slate-950/40" @click.self="filtersOpen = false" @keydown.escape.window="filtersOpen = false">
            <div class="absolute inset-y-0 left-0 w-[min(22rem,90vw)] overflow-y-auto bg-white p-5 shadow-2xl">
                <div class="mb-5 flex items-center justify-between">
                    <span class="text-base font-semibold text-gray-900">Browse software</span>
                    <button type="button" @click="filtersOpen = false" class="rounded-md p-2 text-gray-500 hover:bg-gray-100" aria-label="Close filters">&#10005;</button>
                </div>
                @include('products.partials._browse')
            </div>
        </div>
    </div>
    @endif

    <div class="flex-shrink-0 z-10 relative" style="background-color: var(--color-body-bg, #ffffff);">
    @guest
        @if(request()->routeIs('products.byMonth', 'products.byYear'))
            <x-site-intro-card class="md:hidden" />
        @endif
    @endguest

    @if($isWeeklyListing)
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 pb-4 pt-2">
            <h1 class="text-[24px] font-semibold text-gray-900">{{ request()->routeIs('home') ? 'Top SaaS tools of the week' : 'Top products of the week' }}</h1>
            @if(!empty($nextLaunchTime))
                @php
                    $remainingSeconds = max(0, strtotime($nextLaunchTime) - time());
                    $remainingDays = intdiv($remainingSeconds, 86400);
                    $remainingTime = sprintf('%02dh %02dm %02ds', intdiv($remainingSeconds, 3600) % 24, intdiv($remainingSeconds, 60) % 60, $remainingSeconds % 60);
                @endphp
                <p class="whitespace-nowrap text-sm tabular-nums text-gray-600" x-data="nextLaunchCountdown()">
                    Next launch in
                    <time x-ref="launchTime" datetime="{{ $nextLaunchTime }}" class="font-mono font-semibold text-gray-900">{{ $remainingDays > 0 ? $remainingDays.'d '.$remainingTime : $remainingTime }}</time>
                </p>
            @endif
        </div>
    @endif

    @if(request()->routeIs('home'))
        <p class="max-w-prose px-4 pb-4 text-sm leading-relaxed text-gray-700">
            Discover and launch SaaS tools on Software on the Web. Browse this week’s launches below.
            New listings get a chance to be seen, and community activity helps rank established listings.
            Paid placements are marked as promoted.
            <a href="{{ route('about') }}#how-rankings-work" class="underline underline-offset-2">How rankings work</a>.
        </p>
    @endif
    </div>

    @if(!isset($isCategoryPage) || !$isCategoryPage)
        <div @class([
            'z-10 flex-shrink-0 border-b border-gray-100 px-4 py-2 shadow-sm',
        ]) style="background-color: var(--color-body-bg, #ffffff);">
            <div class="flex justify-between items-center text-xs" x-data="weekNavigationScroller()" x-init="init()">
                <button type="button" aria-label="Scroll to earlier weeks" @click="scroll('left')" class="min-h-6 min-w-6 px-2 text-sm cursor-pointer text-gray-600 hover:text-rose-500">
                    &larr;
                </button>
                <div class="flex-1 flex overflow-x-auto scrollbar-hide mx-4" x-ref="container">
                    @foreach(($weekNavigationItems ?? []) as $weekItem)
                        <a href="{{ $weekItem['url'] }}" wire:navigate.hover
                           id="week-{{ $weekItem['year'] }}-{{ $weekItem['week'] }}"
                           @if($weekItem['isSelected']) aria-current="page" @endif
                           @class([
                               'flex-shrink-0 w-[25%] md:w-[14.2857%] py-1 rounded text-center',
                               'bg-gray-200 text-gray-700 font-bold' => $weekItem['isSelected'],
                               'text-primary-500 font-bold' => $weekItem['isCurrent'] && !$weekItem['isSelected'],
                               'hover:bg-gray-100' => !$weekItem['isSelected'] && !$weekItem['isCurrent'],
                           ])>
                            <span>{{ $weekItem['label'] }}</span>
                        </a>
                    @endforeach
                </div>
                <button type="button" aria-label="Scroll to later weeks" @click="scroll('right')" class="min-h-6 min-w-6 px-2 cursor-pointer text-sm text-gray-600 hover:text-rose-500">
                    &rarr;
                </button>
            </div>
        </div>
    @endif

    <div class="flex-shrink-0" style="background-color: var(--color-body-bg, #ffffff);">

    @if(isset($weekOfYear) && isset($year))
        <x-week-header :week="$weekOfYear" :year="$year" :start-date="$startOfWeek" :end-date="$endOfWeek" />
    @endif

    @if(isset($isCategoryPage) && $isCategoryPage && isset($category))
        @php
            $breadcrumbItems = [['label' => 'Home', 'link' => route('home')], ...$categoryBreadcrumbs];
        @endphp
        <header class="px-4 pb-4 pt-6">
            <x-category-breadcrumbs :items="$categoryBreadcrumbs" />
            <h1 class="text-xl font-semibold text-gray-950">{{ $title }}</h1>
            <p class="mt-3 text-sm text-gray-800">{{ $pageIntro }}</p>
        </header>

        @push('structured-data')
            <script type="application/ld+json">{!! json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(fn (array $item, int $index) => [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'name' => $item['label'],
                    'item' => $item['link'] ?? $categoryCanonicalUrl,
                ], $breadcrumbItems, array_keys($breadcrumbItems)),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @endpush
    @endif
    </div>

    <!-- Product List Container -->
    <div class="flex-1 min-h-[400px] flex flex-col" style="background-color: var(--color-body-bg, #ffffff);">
        @if(isset($isFuture) && $isFuture)
            <div class="flex-1 flex flex-col items-center justify-center p-8 text-center">
                <div class="w-24 h-24 mb-6 text-gray-200">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <h2 class="text-xl font-bold text-gray-800 mb-2">The week is coming soon...</h2>
                <p class="text-gray-500 max-w-xs">We're gathering the best software for this upcoming week. Check back later!</p>
            </div>
        @else
            <div class="md:space-y-1">
                @include('partials.products_list', [
                    'regularProducts' => $regularProducts ?? collect(),
                    'promotedProducts' => $promotedProducts ?? collect(),
                    'belowProductListingAd' => $belowProductListingAd ?? null,
                    'belowProductListingAdPosition' => $belowProductListingAdPosition ?? null
                ])
            </div>

            @if(!empty($isCategoryPage))
                <x-research-links :products="$regularProducts->items()" :heading="$category->name.' alternatives and comparisons'" />
            @endif

            @if(!empty($isCategoryPage) && ($lastPage ?? 1) > 1)
                <nav class="flex items-center justify-between border-t border-gray-100 px-4 py-6 text-sm" aria-label="Product pages">
                    @if(!empty($categoryPagination['previous_url']))
                        <a href="{{ $categoryPagination['previous_url'] }}" wire:navigate.hover class="font-semibold text-primary-600 hover:text-primary-700">&larr; Previous</a>
                    @else
                        <span></span>
                    @endif

                    <span class="text-xs text-gray-500">Page {{ $currentPage }} of {{ $lastPage }}</span>

                    @if(!empty($categoryPagination['next_url']))
                        <a href="{{ $categoryPagination['next_url'] }}" wire:navigate.hover class="font-semibold text-primary-600 hover:text-primary-700">Load more products &rarr;</a>
                    @else
                        <span></span>
                    @endif
                </nav>
            @endif

            @include('partials.week_pagination', [
                'weekPagination' => $weekPagination ?? ['previous' => null, 'weeks' => []],
            ])
        @endif
    </div>
@endsection

@push('styles')
<style>
    .scrollbar-hide::-webkit-scrollbar {
        display: none;
    }
    .scrollbar-hide {
        -ms-overflow-style: none;
        scrollbar-width: none;
    }
</style>
@endpush

@push('scripts')
<script>
    function nextLaunchCountdown() {
        const second = 1000;
        const minute = 60;
        const hour = 60 * minute;
        const day = 24 * hour;
        const weekMilliseconds = 7 * day * second;
        const pad = value => String(value).padStart(2, '0');

        return {
            timeout: null,
            launchAt: null,
            init() {
                this.launchAt = Date.parse(this.$refs.launchTime.dateTime);
                this.update();
            },
            update() {
                const now = Date.now();
                const launchTime = this.$refs.launchTime;

                // Roll forward by whole UTC weeks, including when the page was cached.
                if (now >= this.launchAt) {
                    this.launchAt += (Math.floor((now - this.launchAt) / weekMilliseconds) + 1) * weekMilliseconds;
                    launchTime.dateTime = new Date(this.launchAt).toISOString();
                }

                const remaining = this.launchAt - now;
                const seconds = Math.ceil(remaining / second);
                const days = Math.floor(seconds / day);
                const hours = Math.floor(seconds / hour) % 24;
                const minutes = Math.floor(seconds / minute) % 60;
                const daysPrefix = days > 0 ? `${days}d ` : '';
                launchTime.textContent = `${daysPrefix}${pad(hours)}h ${pad(minutes)}m ${pad(seconds % minute)}s`;
                this.timeout = setTimeout(() => this.update(), remaining % second || second);
            },
            destroy() {
                clearTimeout(this.timeout);
            },
        };
    }

    function weekNavigationScroller() {
        return {
            init() {
                this.$nextTick(() => {
                    const targetElement = this.$refs.container.querySelector('[aria-current="page"]');
                    if (targetElement) {
                        const container = this.$refs.container;
                        const offset = targetElement.getBoundingClientRect().left - container.getBoundingClientRect().left;
                        container.scrollLeft += offset - (container.clientWidth - targetElement.offsetWidth) / 2;
                    }
                });
            },
            scroll(direction) {
                const container = this.$refs.container;
                const scrollAmount = container.clientWidth; // Scroll exactly one view width (7 items)
                if (direction === 'left') {
                    container.scrollBy({ left: -scrollAmount, behavior: 'smooth' });
                } else {
                    container.scrollBy({ left: scrollAmount, behavior: 'smooth' });
                }
            }
        }
    }
</script>
@endpush
