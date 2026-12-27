<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @include('partials.site-search-state') x-init="() => {
        window.addEventListener('popstate', handlePopState.bind($data));
        initialPath = window.location.pathname;
        
        const initialProductSlugMatch = window.location.pathname.match(/^\/product\/([a-zA-Z0-9-]+)$/);
        if (initialProductSlugMatch && initialProductSlugMatch[1]) {
            console.log('Initial load on product page:', initialProductSlugMatch[1]);
        }
    }"
    @keydown.window="handleSearchShortcut($event)"
    @open-search-modal.window="openSearchModal()"
    @close-search-modal-from-js.window="closeSearchModal()" @open-login-modal.window="
        fetch('/set-intended-url', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ url: window.location.href })
        }).then(() => {
            $dispatch('open-modal', { name: 'login-required-modal' });
        });
    ">

<head>
    <script>
        function handlePopState(event) {
            // This is a placeholder function to prevent the "handlePopState is not defined" error.
            // You can add your own logic here to handle popstate events if needed.
            console.log('popstate event:', event);
        }
    </script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <script>
        window.appendDelayedHtml = function (container, html) {
            if (!container || !html) {
                return;
            }

            const fragment = document.createDocumentFragment();
            const div = document.createElement('div');
            div.innerHTML = html;

            Array.from(div.childNodes).forEach(node => {
                if (node.nodeName === 'SCRIPT') {
                    const newScript = document.createElement('script');
                    Array.from(node.attributes).forEach(attr => newScript.setAttribute(attr.name, attr.value));
                    newScript.appendChild(document.createTextNode(node.innerHTML));
                    fragment.appendChild(newScript);
                } else {
                    fragment.appendChild(node.cloneNode(true));
                }
            });

            container.appendChild(fragment);
        };

        window.processDelayedTemplate = function (template) {
            if (!template || template.dataset.processed === 'true') {
                return;
            }

            template.dataset.processed = 'true';
            window.appendDelayedHtml(template.parentElement, template.innerHTML);
        };

        window.fetchDelayedAssets = async function () {
            if (window.delayedAssetsLoaded || window.delayedAssetsLoading) return;

            window.delayedAssetsLoading = true;

            try {
                const routeName = document.body?.dataset?.routeName || '';
                const path = window.location.pathname || '/';
                const response = await fetch(`/api/deferred-assets?route_name=${encodeURIComponent(routeName)}&path=${encodeURIComponent(path)}`);

                if (!response.ok) {
                    throw new Error('Failed to load deferred assets.');
                }

                const data = await response.json();

                if (data.ga_code) {
                    window.appendDelayedHtml(document.head, data.ga_code);
                }

                (data.head_snippets || []).forEach((html) => window.appendDelayedHtml(document.head, html));
                (data.body_snippets || []).forEach((html) => window.appendDelayedHtml(document.body, html));

                const sidebarContainer = document.querySelector('.sidebar-snippets-container');
                if (sidebarContainer) {
                    (data.sidebar_snippets || []).forEach((html) => window.appendDelayedHtml(sidebarContainer, html));
                }

                window.delayedAssetsLoaded = true;
            } catch (error) {
                console.error('Deferred asset loading error:', error);
            } finally {
                window.delayedAssetsLoading = false;
            }
        };

        window.loadDelayedScripts = function () {
            if (window.delayedScriptsLoaded) return;
            window.delayedScriptsLoaded = true;

            window.fetchDelayedAssets();
            document.querySelectorAll('template.delayed-head-snippet').forEach(window.processDelayedTemplate);
            document.querySelectorAll('template.delayed-body-snippet').forEach(window.processDelayedTemplate);

        };

        if (!window.delayedScriptsLoaded) {
            const events = ['keydown', 'touchmove', 'touchstart', 'wheel', 'scroll',
                @js(request()->routeIs('products.show') ? 'pointerdown' : 'mouseover')];
            events.forEach(event => {
                window.addEventListener(event, window.loadDelayedScripts, { once: true, passive: true });
            });
        } else {
            document.addEventListener('livewire:navigated', () => {
                document.querySelectorAll('template.delayed-head-snippet, template.delayed-body-snippet')
                    .forEach(window.processDelayedTemplate);
            }, { once: true });
        }
    </script>

    <title>@yield('title', $meta_title ?? 'Software on the Web')</title>
    <meta name="description" content="@yield('meta_description', $meta_description ?? '')">
    <meta name="robots" content="@yield('robots', 'index, follow, max-image-preview:large')">

    @php
        $canonicalProduct = request()->route('product');
        $canonicalProductSlug = is_object($canonicalProduct) ? ($canonicalProduct->slug ?? null) : $canonicalProduct;
        $canonicalCategory = request()->route('category');
        $canonicalCategorySlug = is_object($canonicalCategory) ? ($canonicalCategory->slug ?? null) : $canonicalCategory;
    @endphp

    @hasSection('canonical')
        @yield('canonical')
    @elseif(request()->routeIs('products.byWeek'))
        <link rel="canonical"
            href="{{ route('products.byWeek', ['year' => request()->route('year'), 'week' => request()->route('week')]) }}" />
    @elseif(request()->routeIs('products.byDate'))
        <link rel="canonical" href="{{ url()->current() }}" />
    @elseif(request()->routeIs('products.byMonth'))
        <link rel="canonical"
            href="{{ route('products.byMonth', ['year' => request()->route('year'), 'month' => request()->route('month')]) }}" />
    @elseif(request()->routeIs('products.byYear'))
        <link rel="canonical" href="{{ route('products.byYear', ['year' => request()->route('year')]) }}" />
    @elseif(request()->routeIs('home'))
        <link rel="canonical" href="{{ route('home') }}" />
    @elseif(request()->routeIs('products.show') && filled($canonicalProductSlug))
        <link rel="canonical" href="{{ route('products.show', ['product' => $canonicalProductSlug]) }}" />
    @elseif(request()->routeIs('categories.show') && filled($canonicalCategorySlug))
        <link rel="canonical" href="{{ route('categories.show', ['category' => $canonicalCategorySlug]) }}" />
    @elseif(request()->routeIs('use-cases.show', 'best-for.show', 'platforms.show') && isset($category))
        <link rel="canonical" href="{{ $category->publicUrl() }}" />
    @else
        @php
            $fallbackCanonical = url()->current();
            $queryPage = request()->query('page');
            if (is_scalar($queryPage) && preg_match('/^[1-9][0-9]*$/D', (string) $queryPage) && (int) $queryPage > 1) {
                $fallbackCanonical .= '?page='.(int) $queryPage;
            }
        @endphp
        <link rel="canonical" href="{{ $fallbackCanonical }}" />
    @endif

    @yield('preloads')

    <meta name="application-name" content="{{ config('app.name', 'Software on the Web') }}">
    <meta property="og:site_name" content="{{ config('app.name', 'Software on the Web') }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="@yield('title', $meta_title ?? 'Software on the Web')">
    <meta property="og:description" content="@yield('meta_description', $meta_description ?? '')">
    @php
        $resolvedSocialImage = filled($meta_og_image ?? null) ? $meta_og_image : ($globalDefaultOgImageUrl ?? null);
    @endphp
    <meta name="twitter:card" content="{{ $resolvedSocialImage ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="@yield('title', $meta_title ?? 'Software on the Web')">
    <meta name="twitter:description" content="@yield('meta_description', $meta_description ?? '')">
    @stack('structured-data')
    @stack('alternate-formats')
    @include('partials.social-image-meta')
    @php
        $customLogoUrl = config('theme.logo_url');
        $siteLogo = $customLogoUrl ? \Illuminate\Support\Facades\Storage::url($customLogoUrl) : asset('favicon/apple-touch-icon.png');
    @endphp
    <meta property="og:logo" content="{{ $siteLogo }}">


    @if(config('theme.font_url'))
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="{{ config('theme.font_url') }}" rel="stylesheet" media="print" onload="this.media='all'">
        <noscript>
            <link href="{{ config('theme.font_url') }}" rel="stylesheet">
        </noscript>
    @elseif(config('theme.font_family', 'Inter') === 'Inter')
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100;200;300;400;500;600;700;800;900&display=swap"
            rel="stylesheet" media="print" onload="this.media='all'">
        <noscript>
            <link
                href="https://fonts.googleapis.com/css2?family=Inter:wght@100;200;300;400;500;600;700;800;900&display=swap"
                rel="stylesheet">
        </noscript>
    @endif


    @php
        $fontFamily = config('theme.font_family', 'Inter');
        $fontCssStack = config('theme.font_css_stack', "'Inter', sans-serif");
        $siteFontColor = config('theme.font_color', '#111827');
        $siteBodyTextColor = config('theme.body_text_color', '#4b5563');
        $primaryPalette = config('theme.primary_palette', []);
        $primaryHexColor = $primaryPalette['500'] ?? config('theme.primary_color', '#3b82f6');

        // Determine intelligent default for button text color
        $primaryButtonTextColor = config('theme.primary_button_text_color');
        if (!$primaryButtonTextColor) {
            $r = hexdec(substr($primaryHexColor, 1, 2));
            $g = hexdec(substr($primaryHexColor, 3, 2));
            $b = hexdec(substr($primaryHexColor, 5, 2));
            $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
            $primaryButtonTextColor = ($yiq >= 128) ? '#000000' : '#ffffff';
        }
    @endphp

    <style>
        :root {
            --font-family-sans: {!! $fontCssStack !!};
            --color-site-text: {{ $siteFontColor }};
            --color-site-body-text: {{ $siteBodyTextColor }};
            --color-primary-50: {{ $primaryPalette['50'] ?? '#eff6ff' }};
            --color-primary-100: {{ $primaryPalette['100'] ?? '#dbeafe' }};
            --color-primary-200: {{ $primaryPalette['200'] ?? '#bfdbfe' }};
            --color-primary-300: {{ $primaryPalette['300'] ?? '#93c5fd' }};
            --color-primary-400: {{ $primaryPalette['400'] ?? '#60a5fa' }};
            --color-primary-500: {{ $primaryHexColor }};
            --color-primary-600: {{ $primaryPalette['600'] ?? '#2563eb' }};
            --color-primary-700: {{ $primaryPalette['700'] ?? '#1d4ed8' }};
            --color-primary-800: {{ $primaryPalette['800'] ?? '#1e40af' }};
            --color-primary-900: {{ $primaryPalette['900'] ?? '#1e3a8a' }};
            --color-primary-button-text: {{ $primaryButtonTextColor }};
            --color-navbar-bg: {{ config('theme.navbar_bg_color', '#ffffff') }};
            --color-body-bg: {{ config('theme.body_bg_color', '#ffffff') }};
            --color-product-hover: {{ config('theme.product_hover_color', '#f9fafb') }};
        }

        html,
        body {
            font-family: var(--font-family-sans);
            background-color: var(--color-body-bg);
            color: var(--color-site-body-text);
        }

        [x-cloak] {
            display: none !important;
        }

        .product-card:hover {
            background-color: var(--color-product-hover);
        }

        [v-cloak] {
            display: none;
        }

        [data-modal-scroll-lock-fixed] {
            padding-right: var(--modal-scrollbar-compensation, 0px);
        }

        :root {
            --site-header-height: 7rem;
            --site-header-offset: calc(var(--site-header-height) + var(--startupbar-top, 0px));
        }

        body[data-route-name="login"] [data-site-top-bar-controls],
        body[data-route-name="login"] [data-category-navigation-row] {
            display: none;
        }

        body[data-route-name="login"] [data-site-top-bar] {
            height: 3.5rem;
        }

        body[data-route-name="login"] {
            --site-header-height: 3.5rem;
            --site-header-offset: calc(var(--site-header-height) + var(--startupbar-top, 0px));
        }

        .custom-page-blank {
            --site-header-height: 3.5rem;
            --site-header-offset: calc(var(--site-header-height) + var(--startupbar-top, 0px));
        }

        html[data-reserve-startupbar] {
            /* The vendor uses a 36px base bar on desktop and mobile. */
            --startupbar-top: 36px;
        }

        html[data-reserve-startupbar] body {
            /* Replace the loader's inline body padding with the first-paint reservation. */
            padding-top: var(--startupbar-top) !important;
        }

        html[data-reserve-startupbar] [data-site-top-bar] {
            top: var(--startupbar-top);
        }

        html[data-reserve-startupbar] iframe[data-startupbar-frame="1"][style*="position: static"] {
            /* Keep the vendor's in-flow iPhone frame inside the reserved band. */
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            z-index: 2147483647;
        }

        @media (max-width: 767px) {
            .custom-page-blank [data-site-top-bar-controls] {
                display: none;
            }
        }

        @media (min-width: 768px) {
            .site-header-padding {
                padding-top: var(--site-content-offset, var(--site-header-height));
            }

            .site-header-sticky {
                top: var(--site-header-offset);
            }
        }
    </style>

    @include('partials.theme.favicon-links')

    @include('partials.public-styles')
    @livewireStyles

    @stack('styles')
    <!-- Schema markup -->
    @php
        $websiteSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => url('/').'/#website',
            'name' => config('app.name', 'Software on the Web'),
            'alternateName' => ['softwareontheweb.com', 'SOTW'],
            'url' => rtrim(config('app.url', 'https://softwareontheweb.com'), '/'),
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($websiteSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    @include('partials.header-code-injection', ['reserveStartupBarSpace' => true])

    @include('partials.agent-head')
</head>

<body class="font-sans antialiased" style="background-color: var(--color-body-bg);" x-data="{}" data-is-authenticated="{{ Auth::check() ? '1' : '0' }}"
    data-login-url="{{ route('login') }}" data-csrf-token="{{ csrf_token() }}" data-auth-sync-event="{{ session('auth_sync_event', '') }}"
    data-auth-session-state="{{ Auth::check() ? 'authenticated' : 'guest' }}"
    data-route-name="{{ Route::currentRouteName() }}">

    @php
        $isArticleEditorRoute = request()->routeIs(
            'articles.create',
            'articles.edit',
            'admin.articles.posts.create',
            'admin.articles.posts.edit'
        );
        $isPseoRoute = request()->routeIs('pseo.*');
        $defaultPseoPagePadding = 'px-4 sm:px-6 lg:px-10 xl:px-12';
    @endphp

    @if(request()->routeIs('home', 'products.byWeek') || ($publicStyleProfile ?? null) === 'product')
        @include('partials.directory-layout')
    @elseif($blankPageTemplate ?? false)
        <div class="custom-page-blank flex min-h-screen flex-col">
            <x-top-bar :show-category-navigation="false" :show-on-mobile="true" />
            <main class="mx-auto w-full max-w-6xl min-w-0 flex-1 px-4 pb-12 pt-20 sm:px-8">
                @yield('content')
            </main>
            <x-footer />
        </div>
    @else
    <x-main-content-layout :main-content-max-width="$mainContentMaxWidth ?? ($isArticleEditorRoute ? 'max-w-none' : 'max-w-3xl')"
        :sidebar-sticky="!$isArticleEditorRoute"
        :sidebar-sections="$pageSidebarSections ?? null"
        :lock-height="$lockHeight ?? false"
        :container-max-width="$containerMaxWidth ?? ($isArticleEditorRoute ? 'max-w-none' : 'max-w-7xl')"
        :hide-sidebar="$hideSidebar ?? $isArticleEditorRoute"
        :hide-sidebar-content="filled(trim($__env->yieldContent('hide_sidebar_content')))"
        :distraction-free="$isArticleEditorRoute"
        :hide-desktop-page-header="filled(trim($__env->yieldContent('hide_desktop_page_header')))"
        :mobile-page-header-only="!empty($isCategoryPage) || filled(trim($__env->yieldContent('mobile_page_header_only')))"
        :header-padding="$headerPadding ?? ($isPseoRoute ? $defaultPseoPagePadding : 'px-4 sm:px-6 lg:px-8')"
        :main-padding="$mainPadding ?? ($isPseoRoute ? $defaultPseoPagePadding : 'px-4 sm:px-6 lg:px-8')">
        <x-slot:before_title>
            @hasSection('before_header_title')
                @yield('before_header_title')
            @endif
        </x-slot:before_title>
        <x-slot:title>
            @hasSection('header-title')
                @yield('header-title')
            @else
                {!! $title ?? '' !!}
            @endif
        </x-slot:title>
        <x-slot:actions>
            @yield('actions')
        </x-slot:actions>

        <x-slot:below_header>
            @hasSection('below_header')
                @yield('below_header')
            @endif
        </x-slot:below_header>


        <x-slot:right_sidebar_content>
            @if(isset($pageSidebarSections))
                @include('site.partials.custom-page-sidebar')
            @elseif(View::hasSection('right_sidebar_content'))
                @yield('right_sidebar_content')
            @else
                <div class="space-y-6">
                    <div class="sidebar-snippets-container w-full overflow-x-auto">
                    </div>
                    @include('partials._right-sidebar')
                    {{ $right_sidebar_content ?? '' }}
                    @if(request()->routeIs('todolists.*'))
                        @include('todolists._lists')
                    @endif
                </div>
            @endif
        </x-slot:right_sidebar_content>

        @hasSection('left_sidebar_content')
            <x-slot:left_sidebar_content>
                @yield('left_sidebar_content')
            </x-slot:left_sidebar_content>
        @endif

        @if (isset($slot))
            {{ $slot }}
        @else
            @yield('content')
        @endif
    </x-main-content-layout>
    @endif

    <div x-show="searchModalOpen && searchModalLoading && !searchModalLoaded" x-cloak
        class="fixed inset-0 z-[100] overflow-y-auto bg-slate-950/45 px-4 py-6 sm:px-6 md:py-16"
        @click.self="closeSearchModal()" @keydown.escape.window="closeSearchModal()">
        <div class="mx-auto w-full max-w-lg">
            <div class="rounded-xl border border-gray-200 bg-white px-6 py-10 text-center shadow-2xl">
                <p class="text-sm font-medium text-gray-900">Loading search...</p>
                <p class="mt-2 text-sm text-gray-500">Preparing products and categories.</p>
            </div>
        </div>
    </div>
    <div x-show="searchModalOpen && searchModalError" x-cloak
        class="fixed inset-0 z-[100] overflow-y-auto bg-slate-950/45 px-4 py-6 sm:px-6 md:py-16"
        @click.self="closeSearchModal()" @keydown.escape.window="closeSearchModal()">
        <div class="mx-auto w-full max-w-lg">
            <div class="rounded-xl border border-gray-200 bg-white px-6 py-10 text-center shadow-2xl">
                <p class="text-sm font-medium text-gray-900" x-text="searchModalError"></p>
                <button type="button" @click="closeSearchModal()"
                    class="mt-4 inline-flex items-center justify-center rounded-full border border-gray-200 bg-white px-4 py-2 text-sm font-semibold text-gray-700 transition hover:border-gray-300 hover:bg-gray-50 hover:text-gray-900">
                    Close
                </button>
            </div>
        </div>
    </div>
    <div id="searchModalContent" data-url="{{ route('search.modal-content') }}"></div>
    <x-feedback-modal />

    @livewireScripts
    @stack('scripts')
    @stack('form-scripts')

    @php
        $shouldEagerLoadLoginModal = session('status') === 'otp-sent' || $errors->has('email') || $errors->has('otp');
    @endphp
    <x-modal name="login-required-modal" :show="$shouldEagerLoadLoginModal" maxWidth="lg" :scrollable="false" :hideScrollbar="true" viewportPadding="compact" focusable>
        @if($shouldEagerLoadLoginModal)
            @include('auth.partials.login-modal-content')
        @else
            <div
                x-data="{
                    loaded: false,
                    loading: false,
                    async load() {
                        if (this.loaded || this.loading) {
                            return;
                        }

                        this.loading = true;

                        try {
                            const response = await fetch('{{ route('auth.login-modal-content', absolute: false) }}', {
                                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            });

                            if (!response.ok) {
                                throw new Error('Failed to load login modal.');
                            }

                            this.$refs.content.innerHTML = await response.text();
                            window.Alpine?.initTree(this.$refs.content);
                            this.loaded = true;

                            this.$nextTick(() => {
                                this.$refs.content.querySelector('a, button, input:not([type=&quot;hidden&quot;]), textarea, select, [tabindex]:not([tabindex=&quot;-1&quot;])')?.focus();
                            });
                        } catch (error) {
                            console.error('Login modal loading error:', error);
                        } finally {
                            this.loading = false;
                        }
                    }
                }"
                @open-modal.window="if ($event.detail.name === 'login-required-modal') load()"
                class="px-8 py-6 sm:px-10"
            >
                <div x-show="loading" class="py-12 text-center text-sm text-gray-500">Loading sign-in options...</div>
                <div x-ref="content"></div>
            </div>
        @endif
    </x-modal>

    <script>
        window.isAuthenticated = document.body.dataset.isAuthenticated === '1';
        window.loginUrl = document.body.dataset.loginUrl;
        window.csrfToken = document.body.dataset.csrfToken;
        window.primaryColorCssVar = 'var(--color-primary-500)';
    </script>
</body>

</html>
