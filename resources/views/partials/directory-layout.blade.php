@php
    $stats = app(\App\Services\HeaderStatsService::class)->get();
    $isProductDetail = ($publicStyleProfile ?? null) === 'product';
@endphp
<div class="weekly-page" @if(!$isProductDetail) data-weekly-feed @endif x-data="{ dark: false }" :data-theme="dark ? 'dark' : 'light'"
    x-init="() => { try { dark = localStorage.getItem('sotw:weekly-theme') === 'dark' } catch {}
        $watch('dark', enabled => { try { localStorage.setItem('sotw:weekly-theme', enabled ? 'dark' : 'light') } catch {} }) }">
    @include('partials.directory-header')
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
    @include('partials.directory-launch', ['compactLaunch' => true])
</div>
