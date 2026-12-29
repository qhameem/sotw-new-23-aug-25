@unless($distractionFree)
    @include('partials.directory-header', ['fixedHeader' => $lockHeight])
@endunless

<div data-site-content-layout @class(['flex flex-col min-h-screen', 'md:h-screen' => $lockHeight])>

    <!-- Body Container (Middle + Right Columns) -->
    <div class="flex-1 flex flex-col md:flex-row min-h-0 w-full relative z-0">
        <div
            @class([
                'flex flex-col lg:flex-row flex-1 min-w-0',
                'weekly-wrap' => !$distractionFree && !$containerMaxWidth,
                'w-full mx-auto' => $distractionFree || $containerMaxWidth,
                'gap-6 lg:gap-10' => !$distractionFree,
                'md:overflow-visible' => !$lockHeight || request()->routeIs('products.show'),
                'md:overflow-hidden' => $lockHeight && !request()->routeIs('products.show'),
                $containerMaxWidth,
            ])
        >
            @if (isset($left_sidebar_content) && trim($left_sidebar_content))
                <aside @class([
                    'hidden xl:block xl:w-64 flex-shrink-0 order-1 min-h-0 border-r border-gray-100',
                    'site-header-padding' => $lockHeight,
                ])
                    aria-label="Product filters">
                    <div @class([
                        'site-header-sticky p-5 min-h-0 sticky',
                    ])>
                        {!! $left_sidebar_content !!}
                    </div>
                </aside>
            @endif

            <!-- Main Content -->
            <main
                @class([
                    'flex-1 w-full min-w-0 order-1 md:order-2 min-h-0',
                    'site-header-padding' => !$distractionFree && $lockHeight,
                    'pt-4 lg:pt-[22px]' => !$distractionFree && !$lockHeight,
                    $mainPadding,
                    $mainContentMaxWidth,
                    'md:flex md:flex-col md:h-full' => $lockHeight,
                    'md:overflow-hidden' => $lockHeight && !request()->routeIs('home', 'products.byWeek', 'products.byDate', 'categories.show*', 'use-cases.show*', 'best-for.show*', 'platforms.show*', 'products.search')
                ])
                @if($hideSidebar)
                    style="max-width: none; width: 100%; flex-basis: 100%;"
                @endif
            >
                <div @class(['flex-shrink-0', 'md:hidden' => $mobilePageHeaderOnly])>
                    @unless($hideDesktopPageHeader ?? false)
                        <x-page-header :padding="$headerPadding" :hide-desktop="$mobilePageHeaderOnly">
                            @if (isset($before_title))
                                <x-slot:before_title>
                                    {!! $before_title !!}
                                </x-slot:before_title>
                            @endif
                            <x-slot:title>
                                @unless($mobilePageHeaderOnly)
                                    {!! $title !!}
                                @endunless
                            </x-slot:title>
                            @if (isset($actions))
                                <x-slot:actions>
                                    {!! $actions !!}
                                </x-slot:actions>
                            @endif
                            @if (isset($below_header))
                                <x-slot:below_header>
                                    {{ $below_header }}
                                </x-slot:below_header>
                            @endif
                        </x-page-header>
                    @endunless
                </div>
                <div @class([
                    'min-w-0',
                    'md:flex-1 md:flex md:flex-col min-h-0' => $lockHeight,
                    'md:overflow-hidden' => $lockHeight && !request()->routeIs('home', 'products.byWeek', 'products.byDate', 'categories.show*', 'use-cases.show*', 'best-for.show*', 'platforms.show*', 'products.search'),
                    'md:overflow-y-auto overscroll-contain scrollbar-hide' => $lockHeight && request()->routeIs('home', 'products.byWeek', 'products.byDate', 'categories.show*', 'use-cases.show*', 'best-for.show*', 'platforms.show*', 'products.search')
                ])>
                    {{ $slot }}

                    @if($lockHeight && !$distractionFree)
                        @persist('site-footer')
                            <div class="mt-auto flex-shrink-0 border-t border-gray-100" style="background-color: var(--color-body-bg, #ffffff);">
                                <x-footer />
                            </div>
                        @endpersist
                    @endif
                </div>
            </main>

            <!-- Right Sidebar -->
            @unless($hideSidebar)
                <aside aria-label="Related information" @class([
                    'w-full lg:w-80 flex-shrink-0 order-2 md:order-3 h-auto min-h-0',
                    'mx-auto max-w-[calc(100%-2rem)] lg:mx-0 lg:max-w-none' => (bool) $containerMaxWidth,
                    'site-header-padding' => $lockHeight,
                    'pt-4 lg:pt-[22px]' => !$lockHeight,
                    'md:flex md:flex-col md:h-full' => $lockHeight,
                ])>
                    <div @class([
                        'pb-6 min-h-0',
                        'md:flex-1' => $lockHeight,
                        'md:overflow-hidden' => $lockHeight && !(request()->routeIs('home') && auth()->guest()),
                        'md:overflow-y-auto' => $lockHeight && request()->routeIs('home') && auth()->guest(),
                        'site-header-sticky md:sticky' => $sidebarSticky && !$lockHeight,
                    ])>
                        <div class="space-y-3.5">
                            @yield('weekly_leaders')
                            @if($sidebarSections === null || ($sidebarSections['statistics'] ?? false))
                                @include('partials.directory-stats', ['stats' => $headerStats])
                            @endif
                            @if($sidebarSections === null)
                                @include('partials.directory-launch')
                            @endif
                            @if($sidebarSections === null || ($sidebarSections['launch_readiness'] ?? false))
                                <x-launch-readiness-sidebar-link />
                            @endif
                            @guest
                                @if(request()->routeIs('home', 'stats', 'products.catalog'))
                                    @if(request()->routeIs('home'))
                                        <details class="weekly-about">
                                            <summary>About this directory</summary>
                                            @include('partials._homepage-about-card')
                                        </details>
                                    @else
                                        @include('partials._homepage-about-card')
                                    @endif
                                @endif
                            @endguest
                            @unless($hideSidebarContent)
                                @if (isset($right_sidebar_content) && trim($right_sidebar_content))
                                    {!! $right_sidebar_content !!}
                                @else
                                    @include('partials._right-sidebar')
                                @endif
                            @endunless
                        </div>
                    </div>
                </aside>
            @endunless
        </div>
    </div>

    <!-- Footer Container (Outside Body) -->
    @if(!$distractionFree && !$lockHeight)
        @persist('site-footer')
            <div class="flex-shrink-0 relative w-full z-20" style="background-color: var(--color-body-bg, #ffffff);">
                <x-footer />
            </div>
        @endpersist
    @endif
</div>
