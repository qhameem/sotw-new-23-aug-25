<header @class(['weekly-header', 'weekly-header-fixed' => $fixedHeader ?? false]) data-site-top-bar x-data="{ menu: false }" @keydown.escape.window="menu = false" @click.outside="menu = false">
    <div class="weekly-wrap">
        <a href="{{ route('home') }}" aria-label="{{ config('app.name', 'Software on the Web') }} home"><x-application-logo class="block h-9 w-auto fill-current text-gray-800" /></a>
        <nav id="weekly-nav" :class="{ 'is-open': menu }" aria-label="Main">
            @foreach([
                ['home', 'Discover', ['home', 'products.byWeek']],
                ['categories.index', 'Categories', ['categories.*', 'topics.*', 'software-groups.*', 'use-cases.*', 'best-for.*', 'platforms.*']],
                ['stats', 'Statistics', ['stats']],
                ['pricing', 'Pricing', ['pricing']],
                ['articles.index', 'Blog', ['articles.*']],
                ['products.catalog', 'All products', ['products.catalog'], true],
                ['alternatives.index', 'Alternatives', ['alternatives.index', 'pseo.alternatives'], true],
                ['products.create', 'Submit product', ['products.create'], true],
            ] as $link)
                <a href="{{ route($link[0]) }}" @class(['weekly-mobile' => $link[3] ?? false])
                    @if(request()->routeIs(...$link[2])) aria-current="page" @endif>{{ $link[1] }}</a>
            @endforeach
        </nav>
        <button type="button" class="weekly-search" aria-label="Search software" aria-keyshortcuts="Meta+k Control+k" @click="menu = false; $dispatch('open-search-modal')">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
            <span>Search</span><kbd>⌘ K</kbd>
        </button>
        @guest('web')
            <a href="{{ route('newsletter.index') }}" class="weekly-subscribe">Subscribe</a>
        @endguest
        @auth('web')
            @if(auth('web')->user()->hasRole('admin'))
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
                <notification-bell :user-id="{{ Auth::guard('web')->id() }}" :is-admin="@json(auth('web')->user()->hasRole('admin'))"></notification-bell>
            </div>
        @endauth
        <x-user-dropdown>
            @if(auth('web')->user()?->hasRole('admin'))
                <a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" href="{{ route('admin.product-approvals.index') }}">
                    {{ \App\Models\Product::readyForScheduledPublication()->count() }} Scheduled
                </a>
            @endif
        </x-user-dropdown>
        <x-add-product-button class="weekly-submit" :text-only="true" />
        <button class="weekly-mobile" aria-label="Toggle navigation" aria-controls="weekly-nav" type="button" :aria-expanded="menu" @click="menu = !menu">
            <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
        </button>
    </div>
</header>
