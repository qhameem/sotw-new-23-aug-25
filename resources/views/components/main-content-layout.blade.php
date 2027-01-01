@unless($distractionFree)
    @include('partials.directory-header', ['fixedHeader' => $lockHeight])
@endunless

<div data-site-content-layout @class(['flex flex-col min-h-screen', 'md:h-screen' => $lockHeight])>

    <!-- Body Container (Middle + Right Columns) -->
    <div class="flex-1 flex flex-col md:flex-row min-h-0 w-full relative z-0">
        @php($directory = !$distractionFree && !$lockHeight && !request()->routeIs('admin.*'))
        <x-directory-grid :enabled="$directory" :sidebar="!$hideSidebar"
            :class="$directory ? 'min-w-0' : 'flex flex-col lg:flex-row flex-1 min-w-0 w-full mx-auto '.$containerMaxWidth">
            <!-- Main Content -->
            <main
                @class([
                    'flex-1 w-full min-w-0 order-1 md:order-2 min-h-0',
                    'site-header-padding' => !$distractionFree && $lockHeight,
                    $mainPadding => !$directory,
                    $mainContentMaxWidth => !$directory,
                    'md:flex md:flex-col md:h-full' => $lockHeight,
                    'md:overflow-hidden' => $lockHeight && !request()->routeIs('home', 'products.byWeek', 'products.byDate', 'categories.show*', 'use-cases.show*', 'best-for.show*', 'platforms.show*', 'products.search')
                ])
                @if($hideSidebar)
                    style="max-width: none; width: 100%; flex-basis: 100%;"
                @endif
            >
                <div @class(['flex-shrink-0', 'md:hidden' => $mobilePageHeaderOnly])>
                    @unless($hideDesktopPageHeader ?? false)
                        <x-page-header :padding="$directory ? '' : $headerPadding" :hide-desktop="$mobilePageHeaderOnly">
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
                    @if(isset($left_sidebar_content) && trim($left_sidebar_content))
                        <details class="mb-4 border-b border-gray-100 pb-3">
                            <summary class="w-fit cursor-pointer text-sm font-medium">Browse software</summary>
                            <div class="mt-3 max-h-80 overflow-y-auto">{{ $left_sidebar_content }}</div>
                        </details>
                    @endif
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
                    'w-full min-w-0 flex-shrink-0 order-2 md:order-3 h-auto min-h-0',
                    'lg:w-80' => !$directory,
                    'site-header-padding' => $lockHeight,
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
        </x-directory-grid>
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
