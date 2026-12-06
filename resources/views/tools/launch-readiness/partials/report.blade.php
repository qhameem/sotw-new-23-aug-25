@php
    $summary = $report['summary'] ?? [];
    $launchScore = $report['launch_score'] ?? null;
    $categoryScores = [
        'SEO' => $report['seo_score'] ?? null,
        'AI content signals' => $report['ai_score'] ?? null,
        'Trust' => $report['trust_score'] ?? null,
    ];
    $completedChecks = (int) (($report['passed_checks'] ?? 0) + ($report['warning_checks'] ?? 0) + ($report['failed_checks'] ?? 0));
    $scannedAt = !empty($summary['scanned_at']) ? \Illuminate\Support\Carbon::parse($summary['scanned_at']) : null;
    $totalTestTimeSeconds = isset($summary['total_test_time_seconds']) ? (float) $summary['total_test_time_seconds'] : null;
    $postScanSummaryParts = [];

    if ($scannedAt) {
        $postScanSummaryParts[] = 'Scanned '.$scannedAt->diffForHumans();
    }

    if ($totalTestTimeSeconds !== null) {
        $postScanSummaryParts[] = number_format($totalTestTimeSeconds, 2).'s total test time';
    }

    if ($completedChecks > 0) {
        $postScanSummaryParts[] = $completedChecks.' checks completed';
    }

    $postScanSummary = implode(' • ', $postScanSummaryParts);
    $resolvedToolSlug = request()->route('toolSlug') ?? app(\App\Support\ToolSettings::class)->slug(\App\Support\ToolSettings::LAUNCH_READINESS_KEY);
    $guideLibrary = app(\App\Support\LaunchReadinessGuideLibrary::class);
    $promptIssues = collect($report['categories'] ?? [])->flatMap(function (array $category) {
        return collect($category['checks'] ?? [])
            ->filter(fn (array $check) => in_array($check['status'] ?? null, ['warning', 'fail'], true))
            ->map(function (array $check) use ($category) {
                $lines = [
                    '- ['.strtoupper($check['status']).'] '.($category['label'] ?? 'General').' — '.($check['label'] ?? 'Issue'),
                    '  Finding: '.($check['summary'] ?? 'No details provided.'),
                ];

                if (!empty($check['fix'])) {
                    $lines[] = '  Recommended fix: '.$check['fix'];
                }

                return implode("\n", $lines);
            });
    })->values();
    $remediationPrompt = $promptIssues->isEmpty() ? '' : implode("\n", [
        'Act as a senior web engineer specializing in technical SEO, accessibility, and AI-search visibility.',
        '',
        'Website: '.($summary['final_url'] ?? $summary['submitted_url'] ?? 'Unknown'),
        'Launch-readiness score: '.($launchScore ?? 0).'/100',
        '',
        'Fix every issue listed below:',
        $promptIssues->implode("\n\n"),
        '',
        'Requirements:',
        '1. Inspect the existing codebase before changing anything. Do not assume the framework or stack.',
        '2. Implement durable, production-ready fixes while preserving current behavior and design.',
        '3. Avoid duplicate metadata, conflicting structured data, fabricated claims, and keyword stuffing.',
        '4. Add or update relevant automated tests where practical.',
        '5. Validate each fix and report: files changed, what changed, tests run, and any item requiring manual input.',
        '6. If an issue cannot be fixed safely without business context, explain exactly what information is needed.',
    ]);
@endphp

@if(!empty($markdownUrl) && ($report['status_label'] ?? null) !== 'Waiting to render')
    <div class="mb-4 flex justify-end">
        <a href="{{ $markdownUrl }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50">
            Download Markdown
        </a>
    </div>
@endif

@if(($report['status_label'] ?? null) === 'Waiting to render')
    <div hidden
        x-data
        x-init="
            if (typeof waitForScan !== 'function') {
                submitting = true;
                $nextTick(() => { if ($el.isConnected) submitting = true; });
                const poll = async () => {
                    try {
                        const response = await fetch(@js($pendingResultUrl ?? request()->url()), {
                            headers: { Accept: 'application/json' },
                            cache: 'no-store',
                            signal: AbortSignal.timeout(10000),
                        });
                        if (response.ok && (await response.json()).waiting_to_render === false) {
                            window.location.replace(@js($pendingResultUrl ?? request()->url()));
                            return;
                        }
                    } catch {
                        // Retry temporary network errors.
                    }
                    if ($el.isConnected) setTimeout(poll, 2000);
                };
                setTimeout(poll, 2000);
            }
        ">
    </div>
@elseif($summary['incomplete_reason'] ?? $summary['fatal_error'] ?? (parse_url($summary['final_url'] ?? '', PHP_URL_HOST) === 'consent.google.com' ? 'Google returned a consent page.' : null))
    <section class="space-y-2 rounded-xl border border-amber-200 bg-amber-50 p-5">
        <h2 class="text-lg font-semibold text-slate-900">Scan incomplete</h2>
        <p>{{ $summary['incomplete_reason'] ?? $summary['fatal_error'] ?? 'Google returned a consent page.' }} Unable to verify page-level checks.</p>
        <p class="break-all text-xs">Submitted: {{ $summary['submitted_url'] ?? $summary['normalized_url'] ?? '' }}</p>
        <p class="break-all text-xs">Final: {{ $summary['final_url'] ?? '' }}</p>
    </section>
@else
<div class="space-y-6">
    @if(!empty($summary['partial']))
        <section class="space-y-2 rounded-xl border border-amber-200 bg-amber-50 p-5">
            <h2 class="text-lg font-semibold text-slate-900">Partial report</h2>
            <p>Initial HTML checked. Browser rendering didn’t finish. Scores are available after a full scan.</p>
            <button type="button" @click="$refs.readinessForm.requestSubmit()" class="font-semibold underline">
                Retry full scan
            </button>
        </section>
    @else
    <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm shadow-slate-200/60 sm:p-6">
        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-x-6 gap-y-3 sm:flex-nowrap">
            <x-launch-readiness-score-gauge :score="$launchScore" label="Overall launch score" prominent />
            <div class="min-w-0">
                <p x-cloak x-show="submitting" class="text-lg font-semibold text-slate-900">Running tests...</p>
                <p x-show="!submitting" class="text-lg font-semibold text-slate-900">{{ $report['status_label'] ?? 'Awaiting scan' }}</p>
                <p x-cloak x-show="submitting" class="mt-0.5 text-xs leading-5 text-slate-400">
                    Fetching the page and running checks…
                </p>
                <p x-show="!submitting" class="mt-0.5 text-xs leading-5 text-slate-400">
                    {{ ($summary['fatal_error'] ?? null) ?: ($postScanSummary !== '' ? $postScanSummary : 'Enter a URL and run an audit.') }}
                </p>
                @if(!empty($summary['final_url']))
                    @isset($summary['html_bytes'], $summary['page_fetch_seconds'])
                        <p class="mt-1 text-xs text-slate-600">Page fetch {{ $summary['page_fetch_seconds'] }}s · HTML {{ number_format($summary['html_bytes'] / 1024, 1) }} KiB</p>
                    @endisset
                    <p class="mt-1 break-all text-xs text-slate-600">Submitted: {{ $summary['submitted_url'] ?? $summary['normalized_url'] ?? $summary['final_url'] }}</p>
                    <p class="mt-1 break-all text-xs text-slate-600">Final: {{ $summary['final_url'] }}</p>
                @endif
            </div>
        </div>

        @if(!empty($summary['final_url']))
            <dl class="mt-5 grid grid-cols-3 divide-x divide-slate-200 border-t border-slate-200 pt-4">
                @foreach($categoryScores as $label => $score)
                    <div class="flex min-w-0 flex-col items-center justify-between gap-2 px-2 text-center sm:px-4">
                        <dt class="text-xs font-semibold text-slate-700 sm:text-sm">{{ $label }}</dt>
                        <dd class="flex w-full justify-center">
                            <x-launch-readiness-score-gauge :score="$score" :label="$label" />
                        </dd>
                    </div>
                @endforeach
            </dl>

        @endif
    </section>
    @endif

    @include('tools.launch-readiness.partials.report-checks')
</div>
@endif
