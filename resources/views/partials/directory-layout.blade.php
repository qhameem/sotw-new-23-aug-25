@php
    $stats = app(\App\Services\HeaderStatsService::class)->get();
    $isProductDetail = ($publicStyleProfile ?? null) === 'product';
@endphp
<div class="weekly-page" @if(!$isProductDetail) data-weekly-feed @endif x-data="{ dark: false }" :data-theme="dark ? 'dark' : 'light'"
    x-init="() => { try { dark = localStorage.getItem('sotw:weekly-theme') === 'dark' } catch {}
        $watch('dark', enabled => { try { localStorage.setItem('sotw:weekly-theme', enabled ? 'dark' : 'light') } catch {} }) }">
    @include('partials.directory-header')
    @if(request()->routeIs('home'))
        <div class="weekly-wrap weekly-intro">
            <p><strong>Launch your software for free.</strong> Reach new users and get discovered. Upgrade for a guaranteed permanent listing and a dofollow backlink.</p>
            <a href="{{ route('pricing') }}#launch-steps">How it works <span aria-hidden="true">→</span></a>
        </div>
    @endif
    <div class="weekly-wrap weekly-layout">
        <main>@yield('content')</main>
        <aside aria-label="Related information">
            @if($isProductDetail)
                @yield('product_sidebar')
            @endif
            @include('partials.directory-stats')
            @include('partials.directory-launch')
            @unless($isProductDetail)
                <section class="weekly-panel">
                    <h2>Last week's top 3</h2>
                    @forelse(\App\Support\WeeklyDiscovery::lastWeekTopThree() as $tool)
                        <a class="weekly-leader" href="{{ route('products.show', $tool->slug) }}">
                            @if($logo = \App\Support\ProductLogo::url($tool))
                                <img class="weekly-logo" src="{{ $logo }}" alt="" width="28" height="28" loading="lazy">
                            @else
                                <span class="weekly-logo" aria-hidden="true">{{ \App\Support\ProductLogo::initial($tool) }}</span>
                            @endif
                            <span class="truncate">{{ $tool->name }}</span>
                            <span class="weekly-leader-clicks">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m2 17 7-7 4 4 9-9m-7 0h7v7"/>
                                </svg>
                                {{ number_format($tool->weekly_clicks) }} {{ Str::plural('click', (int) $tool->weekly_clicks) }}
                            </span>
                        </a>
                    @empty
                        <p>No outbound clicks last week.</p>
                    @endforelse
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
    @include('partials.directory-launch', ['compactLaunch' => true])
</div>
