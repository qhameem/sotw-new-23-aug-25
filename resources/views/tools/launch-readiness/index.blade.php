@extends('layouts.launch-readiness')

@section('title', $toolHomepageTitleTag)
@section('og_title', $toolHomepageTitleTag)
@section('meta_description', $toolHomepageMetaDescription)
@section('schema')
    @php
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'WebApplication',
            'name' => $toolBrandingSiteName,
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'url' => url()->current(),
            'description' => 'Free homepage audit for launch readiness, SEO basics, and AI-related content signals.',
            'publisher' => [
                '@type' => 'Organization',
                'name' => config('app.name', 'Software on the Web'),
            ],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@section('tool_content')
    <div
        class="space-y-8"
        x-data="launchReadinessAnalyzer({ csrfToken: @js(csrf_token()), initialNotice: '', hasScanResult: @js(!empty($report['summary']['final_url'])), toolName: @js($toolBrandingSiteName) })"
    >
        <section class="pt-4 text-center">
            <h1 class="text-[28.7px] font-semibold tracking-[-1.5px] text-black sm:text-[52px]">Website Launch Readiness Checker</h1>
            <p class="mx-auto mt-1 max-w-2xl text-[18px] leading-7 text-[#4b5563]">
                Check your site’s SEO, accessibility, trust, and AI content signals before launch. Paste your URL to find issues and get clear steps to fix them.
            </p>
            <div class="mt-5 inline-flex items-center gap-2 rounded-full border border-green-200 bg-green-50 px-4 py-2 text-sm font-medium text-green-800">
                <span class="relative h-2 w-2 shrink-0 rounded-full bg-green-500" aria-hidden="true">
                    <span class="absolute inset-0 rounded-full bg-green-500 opacity-60 motion-safe:animate-ping motion-reduce:hidden"></span>
                </span>
                <span>Free • No signup required</span>
            </div>
        </section>

        @if($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                {{ $errors->first() }}
            </div>
        @endif

        <div x-cloak x-show="errorMessage" x-text="errorMessage" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"></div>
        <div x-cloak x-show="noticeMessage" x-text="noticeMessage" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700"></div>

        @unless($toolTablesReady ?? false)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                The tool database tables are not migrated yet. Run the new migration before using Analyze.
            </div>
        @endunless

        @include('tools.launch-readiness.partials.analyze-form', ['submittedUrl' => old('url')])

        @if($recentHistory->isNotEmpty())
            <section aria-labelledby="recent-public-scans">
                <div class="mb-3 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2">
                    <h2 id="recent-public-scans" class="text-base font-semibold text-slate-900">Recent public scans</h2>
                    <a href="{{ route('launch-readiness.history', ['toolSlug' => $toolSlug]) }}"
                        class="text-sm font-medium text-slate-700 underline underline-offset-4 hover:text-slate-950">View all scans</a>
                </div>

                <ul class="grid gap-3 md:grid-cols-3">
                    @foreach($recentHistory as $scan)
                        @php
                            $host = parse_url($scan->final_url ?: $scan->submitted_url, PHP_URL_HOST);
                            $domain = preg_replace('/^www\./i', '', $host ?: $scan->submitted_url);
                            $pageTitle = trim((string) ($scan->audit_payload['summary']['page_title'] ?? ''));
                        @endphp
                        <li class="min-w-0">
                            <a href="{{ route('launch-readiness.results.show', ['toolSlug' => $toolSlug, 'toolScan' => $scan]) }}"
                                class="group flex h-full items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-slate-400 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-600">
                                <span class="h-10 w-10 shrink-0 overflow-hidden rounded-lg border border-slate-200 bg-slate-50 text-slate-600">
                                    @include('tools.launch-readiness.partials.scan-favicon', ['iconScan' => $scan])
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold text-slate-900 group-hover:underline">{{ $pageTitle ?: $domain }}</span>
                                    @if($pageTitle !== '' && strcasecmp($pageTitle, $domain) !== 0)
                                        <span class="block truncate text-xs text-slate-600">{{ $domain }}</span>
                                    @endif
                                </span>
                                @include('tools.launch-readiness.partials.score-ring', ['score' => $scan->launch_score])
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <p x-cloak x-show="submitting" role="status" class="sr-only">Analyzing...</p>

        <div x-ref="reportContainer" x-show="!submitting" aria-live="polite">
            @if(!empty($report['summary']['final_url']))
                @include('tools.launch-readiness.partials.report', ['report' => $report])
            @endif
        </div>

        <div x-show="!hasScanResult" @if(!empty($report['summary']['final_url'])) x-cloak @endif>
            @include('tools.launch-readiness.partials.checker-guide')
        </div>

        @include('tools.launch-readiness.partials.share-modal')
        @include('tools.launch-readiness.partials.fix-prompt-modal')
    </div>
@endsection
