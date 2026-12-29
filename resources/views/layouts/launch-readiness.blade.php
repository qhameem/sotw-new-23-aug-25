@extends('layouts.app', [
    'blankPageTemplate' => true,
    'meta_title' => 'Launch Readiness Checker',
    'meta_description' => 'Free homepage audit for launch readiness, SEO, and AI visibility.',
    'meta_og_image' => (request()->routeIs('launch-readiness.history') ? ($toolPublicScansSeo['og_image_url'] ?? null) : null) ?? $toolOgImage ?? null,
])

@section('favicon_links')
    @include('tools.launch-readiness.partials.favicon-links')
@endsection

@push('styles')
    @if($toolBrandingFontUrl ?? false)
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="{{ $toolBrandingFontUrl }}" rel="stylesheet">
    @elseif(config('theme.font_family', 'Inter') === 'Inter')
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100;200;300;400;500;600;700;800;900&display=swap"
              rel="stylesheet">
    @endif

    @php
        $fontCssStack = $toolBrandingFontCssStack ?? config('theme.font_css_stack', "'Inter', sans-serif");
    @endphp

    @php
        $branding = app(\App\Support\LaunchReadinessBranding::class);
        $brandColor = $branding->brandColor();
    @endphp
    <style>
        .launch-readiness-public {
            --lr-brand: {{ $brandColor }};
            --lr-button-label: {{ $branding->brandTextColor($brandColor) }};
            --lr-brand-edge: color-mix(in srgb, var(--lr-brand) 72%, black);

            --font-family-sans: {!! $fontCssStack !!};
            --lr-brand-bg: {{ $toolBrandingBackgroundColor ?? '#f5f5f4' }};
            --lr-brand-text: {{ $toolBrandingFontColor ?? '#161616' }};
            --lr-base-font-size: {{ (int) ($toolBrandingFontSize ?? 16) }}px;
            --lr-bg: var(--lr-brand-bg);
            --lr-panel: #ffffff;
            --lr-panel-soft: #f7f7f6;
            --lr-panel-strong: #f0f0ee;
            --lr-text: var(--lr-brand-text);
            --lr-muted: color-mix(in srgb, var(--lr-text) 62%, white 38%);
            --lr-subtle: color-mix(in srgb, var(--lr-text) 48%, white 52%);
            --lr-border: rgba(15, 23, 42, 0.08);
            --lr-sidebar-border: rgba(15, 23, 42, 0.1);
            --lr-accent: var(--lr-brand-text);
            --lr-success: #0f9f6e;
            --lr-warning: #b86e00;
            --lr-danger: #db2955;
        }

        .launch-readiness-public {
            font-family: var(--font-family-sans);
            font-size: var(--lr-base-font-size);
        }
    </style>
@endpush

@section('content')
    @php
        $isPublicScans = request()->routeIs('launch-readiness.history');
        $usesCheckerWidth = $isPublicScans || request()->routeIs('launch-readiness.index', 'launch-readiness.policies.*');
    @endphp
    <div
        class="launch-readiness-public min-w-0"
        style="background: var(--lr-brand-bg); color: var(--lr-brand-text);"
        x-data="launchReadinessAuthModal({
            openOnLoad: @js($errors->has('email') || $errors->has('otp') || session('status') === 'otp-sent'),
            intendedUrl: @js(url()->current()),
        })"
    >
        <div class="border-b border-slate-200/80">
            <div class="mx-auto w-full max-w-6xl px-4 py-3 sm:px-6">
                <div @class([
                    'mx-auto grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-5 gap-y-2 sm:flex sm:flex-wrap sm:gap-x-6',
                    'max-w-4xl' => $usesCheckerWidth,
                    'max-w-5xl' => request()->routeIs('launch-readiness.results.show'),
                    'max-w-3xl' => request()->routeIs('launch-readiness.guides.show'),
                ])>
                    <a href="{{ route('launch-readiness.index', ['toolSlug' => $toolSlug]) }}"
                        aria-label="{{ $toolBrandingSiteName }}"
                        class="flex w-fit shrink-0 items-center gap-2 rounded focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 sm:mr-auto">
                        <img src="{{ $toolBrandingLogoUrl }}" alt="" class="h-10 w-10 object-contain">
                        @if(request()->routeIs('launch-readiness.results.show'))
                            <span class="text-sm font-bold text-slate-900">{{ $toolBrandingSiteName }}</span>
                        @endif
                    </a>

                    <nav aria-label="Checker navigation" class="order-last col-span-2 flex items-center gap-5 sm:order-none sm:gap-7">
                        <a href="{{ route('launch-readiness.history', ['toolSlug' => $toolSlug]) }}"
                            @if($isPublicScans) aria-current="page" @endif
                            @class([
                                'inline-flex items-center gap-1.5 whitespace-nowrap py-2 text-sm font-medium underline-offset-4 transition hover:text-slate-900 hover:underline',
                                'text-slate-900 underline' => $isPublicScans,
                                'text-slate-600' => ! $isPublicScans,
                            ])>
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m3 17 6-6 4 4 8-8m-6 0h6v6" />
                            </svg>
                            <span>Public Scans</span>
                        </a>
                    </nav>

                    <div class="flex shrink-0 items-center justify-self-end">
                        @if($toolUser)
                            @include('tools.launch-readiness.partials.user-menu')
                        @elseif(request()->routeIs('launch-readiness.auth.login'))
                            <a href="{{ $toolPath }}" class="inline-flex h-9 items-center justify-center rounded-full border border-slate-200 px-4 text-sm font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-50">
                                Back
                            </a>
                        @else
                            <button
                                type="button"
                                @click="openSignInModal()"
                                class="inline-flex h-9 items-center justify-center rounded-full border border-slate-200 px-4 text-sm font-medium text-slate-700 transition hover:border-slate-300 hover:bg-slate-50"
                            >
                                Sign in
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 sm:py-10">
            <div @class(['mx-auto max-w-4xl' => $usesCheckerWidth])>
                @yield('tool_content')
            </div>
        </div>

        <div class="border-t border-slate-200/80 bg-white">
            <div class="mx-auto flex max-w-6xl flex-col gap-3 px-4 py-5 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <p>&copy; {{ date('Y') }} {{ $toolBrandingSiteName }}</p>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <a href="{{ route('launch-readiness.history', ['toolSlug' => $toolSlug]) }}" class="transition hover:text-slate-700">Public Scans</a>
                    <a href="{{ route('launch-readiness.policies.terms', ['toolSlug' => $toolSlug]) }}" class="transition hover:text-slate-700">Terms and Conditions</a>
                    <a href="{{ route('launch-readiness.policies.privacy', ['toolSlug' => $toolSlug]) }}" class="transition hover:text-slate-700">Privacy Policy</a>
                    <a href="https://softwareontheweb.com" class="transition hover:text-slate-700">Software on the Web</a>
                </div>
            </div>
            @include('tools.launch-readiness.partials.footer-badges')
        </div>

        @unless($toolUser || request()->routeIs('launch-readiness.auth.login'))
            <div
                x-cloak
                x-show="signInModalOpen"
                x-transition.opacity
                @keydown.escape.window="closeSignInModal()"
                class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/50 px-4 py-6 backdrop-blur-sm"
            >
                <div class="absolute inset-0" @click="closeSignInModal()"></div>

                <div
                    class="relative z-10 w-full max-w-md"
                    @click.stop
                >
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm shadow-slate-200/60">
                        <div class="mb-5 flex items-start justify-between gap-4">
                            <div>
                                <h2 class="text-xl font-semibold tracking-tight text-slate-900">Continue to your tool account</h2>
                                <p class="mt-1 text-sm text-slate-500">
                                    Use Google or email. New tool accounts are created automatically the first time you continue.
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="closeSignInModal()"
                                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-slate-200 text-slate-500 transition hover:bg-slate-50 hover:text-slate-900"
                                aria-label="Close sign in"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                                </svg>
                            </button>
                        </div>

                        @include('tools.launch-readiness.auth.partials.panel', ['intended' => url()->current(), 'embedded' => true])
                    </div>
                </div>
            </div>
        @endunless
    </div>
@endsection
