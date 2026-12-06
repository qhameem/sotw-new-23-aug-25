<?php

namespace App\Http\Controllers;

use App\Jobs\RenderReadinessScan;
use App\Models\ToolScan;
use App\Models\ToolUser;
use App\Services\LaunchReadinessAuditService;
use App\Services\LaunchReadinessMarkdown;
use App\Support\LaunchReadinessGuestSession;
use App\Support\LaunchReadinessPageData;
use App\Support\LaunchReadinessGuideLibrary;
use App\Support\ToolSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LaunchReadinessController extends Controller
{
    private const INCOMPLETE_SCAN_STATUSES = ['Scan incomplete', 'Waiting to render', 'Partial report'];

    public function __construct(
        private readonly LaunchReadinessAuditService $auditService,
        private readonly ToolSettings $toolSettings,
        private readonly LaunchReadinessPageData $pageData,
        private readonly LaunchReadinessGuestSession $guestSession,
        private readonly LaunchReadinessGuideLibrary $guideLibrary,
    ) {}

    public function index(): View
    {
        $tablesReady = $this->toolTablesReady();

        return view('tools.launch-readiness.index', $this->pageData->merge([
            'report' => $this->auditService->pendingReport(),
            'scan' => null,
            'recentHistory' => $this->recentHistory(),
            'toolTablesReady' => $tablesReady,
            'completedScanCount' => $tablesReady
                ? ToolScan::query()->where('tool_key', ToolSettings::LAUNCH_READINESS_KEY)->whereNotIn('status_label', self::INCOMPLETE_SCAN_STATUSES)->count()
                : null,
        ]));
    }

    public function analyze(Request $request): RedirectResponse|JsonResponse
    {
        return $this->handleAnalyze($request);
    }

    private function handleAnalyze(Request $request): RedirectResponse|JsonResponse
    {
        if (! $this->toolTablesReady()) {
            throw ValidationException::withMessages([
                'url' => 'The launch readiness tool tables are not migrated yet. Run the new migration first.',
            ]);
        }

        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'save_to_history' => ['nullable', 'boolean'],
        ]);

        $toolUser = Auth::guard('tool_user')->user();
        $guestHash = $toolUser ? null : $this->guestSession->hash($request);

        $this->ensureDailyLimit($toolUser, $guestHash);

        $report = $this->auditService->run($validated['url'], deferRendering: config('queue.default') !== 'sync');
        $scan = ToolScan::create([
            'tool_user_id' => $toolUser?->id,
            'tool_key' => ToolSettings::LAUNCH_READINESS_KEY,
            'result_token' => (string) Str::uuid(),
            'submitted_url' => $validated['url'],
            'normalized_url' => $report['summary']['normalized_url'],
            'final_url' => $report['summary']['final_url'],
            'final_host' => $report['summary']['final_host'],
            'guest_hash' => $guestHash,
            'launch_score' => $report['launch_score'],
            'seo_score' => $report['seo_score'],
            'ai_score' => $report['ai_score'],
            'trust_score' => $report['trust_score'],
            'passed_checks' => $report['passed_checks'],
            'warning_checks' => $report['warning_checks'],
            'failed_checks' => $report['failed_checks'],
            'status_label' => $report['status_label'],
            'save_to_history' => empty($report['summary']['incomplete_reason']) && empty($report['summary']['partial']) && $request->boolean('save_to_history'),
            'audit_payload' => $report,
            'scanned_at' => now(),
        ]);

        if ($scan->status_label === 'Waiting to render') {
            RenderReadinessScan::dispatch($scan, $request->boolean('save_to_history'));
        }

        if ($request->expectsJson() || $request->ajax()) {
            return $this->scanResponse($scan);
        }

        return redirect()->route('launch-readiness.results.show', [
            'toolSlug' => $this->toolSettings->slug(ToolSettings::LAUNCH_READINESS_KEY),
            'toolScan' => $scan,
        ]);
    }

    private function scanResponse(ToolScan $scan): JsonResponse
    {
        $report = $scan->audit_payload;

        $resultUrl = route('launch-readiness.results.show', [
            'toolSlug' => $this->toolSettings->slug(ToolSettings::LAUNCH_READINESS_KEY),
            'toolScan' => $scan,
        ]);

        return response()->json([
                'progress_step' => $report['progress_step'] ?? 'waiting for a browser slot',
                'waiting_to_render' => $scan->status_label === 'Waiting to render',
                'result_url' => $resultUrl,
                'share_target' => $report['summary']['final_host']
                    ?: (parse_url($report['summary']['final_url'] ?? '', PHP_URL_HOST) ?: parse_url($scan->submitted_url, PHP_URL_HOST) ?: 'your site'),
                'scan_complete' => empty($report['summary']['incomplete_reason']) && empty($report['summary']['partial']),
                'share_summary' => [
                    'launch_score' => $report['launch_score'],
                    'passed_checks' => $report['passed_checks'],
                    'warning_checks' => $report['warning_checks'],
                    'failed_checks' => $report['failed_checks'],
                ],
                'page_title' => (($report['summary']['page_title'] ?? null) ?: 'Launch Readiness Result').' - Software on the Web',
                'notice_message' => $scan->save_to_history || $scan->status_label === 'Waiting to render'
                    ? ''
                    : 'This result was not saved to the public history feed. Anyone with this result URL can still open it.',
                'report_html' => view('tools.launch-readiness.partials.report', [
                    'report' => $report,
                    'pendingResultUrl' => $resultUrl,
                    'markdownUrl' => route('launch-readiness.results.markdown', [
                        'toolSlug' => $this->toolSettings->slug(ToolSettings::LAUNCH_READINESS_KEY),
                        'toolScan' => $scan,
                    ]),
                ])->render(),
            ])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $toolSlug, ToolScan $toolScan): View|JsonResponse
    {
        abort_unless($toolScan->tool_key === ToolSettings::LAUNCH_READINESS_KEY, 404);

        if ($request->expectsJson()) {
            return $this->scanResponse($toolScan);
        }

        return view('tools.launch-readiness.show', $this->pageData->merge([
            'report' => $toolScan->audit_payload,
            'scan' => $toolScan,
            'toolTablesReady' => $this->toolTablesReady(),
        ]));
    }

    public function downloadMarkdown(string $toolSlug, ToolScan $toolScan, LaunchReadinessMarkdown $markdown): \Illuminate\Http\Response
    {
        abort_unless($toolScan->tool_key === ToolSettings::LAUNCH_READINESS_KEY, 404);

        $host = Str::slug((string) $toolScan->final_host) ?: 'website';

        return response($markdown->render($toolScan->audit_payload ?? []), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="launch-readiness-'.Str::limit($host, 100, '').'.md"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function policy(string $toolSlug, string $policy): View
    {
        return view('tools.launch-readiness.policies.'.$policy, $this->pageData->merge());
    }

    public function guide(string $toolSlug, string $guideSlug): View
    {
        $guide = $this->guideLibrary->findBySlug($guideSlug);

        abort_if($guide === null, 404);

        return view('tools.launch-readiness.guide', $this->pageData->merge([
            'guide' => $guide,
            'guideHtml' => Str::markdown($guide['markdown']),
        ]));
    }

    public function redirectHistory(Request $request, string $toolSlug): RedirectResponse
    {
        $destination = route('launch-readiness.history', ['toolSlug' => $toolSlug]);
        $queryString = $request->server('QUERY_STRING', '');

        return redirect()->to($queryString === '' ? $destination : $destination.'?'.$queryString, 301);
    }

    public function history(Request $request): View
    {
        $query = trim((string) $request->query('q'));
        $sort = $request->query('sort') === 'score' ? 'score' : 'latest';
        $viewMode = $request->query('view') === 'list' ? 'list' : 'grid';
        $filters = [
            'all' => 'All scans',
            'high' => '90 and up',
            'medium' => '70 to 89',
            'low' => 'Below 70',
            'errors' => 'Has errors',
        ];
        $filter = $request->query('filter');
        $filter = is_string($filter) && isset($filters[$filter]) ? $filter : 'all';
        $allowedPerPage = ToolSettings::PUBLIC_SCANS_PAGE_SIZES;
        $defaultPerPage = $allowedPerPage[0];
        $perPage = (int) $request->query('per_page', $defaultPerPage);

        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = $defaultPerPage;
        }

        $history = $this->toolTablesReady()
            ? $this->latestHistoryQuery($query, $sort, $filter)
                ->paginate($perPage)
                ->withQueryString()
            : new LengthAwarePaginator(
                items: collect(),
                total: 0,
                perPage: $perPage,
                currentPage: LengthAwarePaginator::resolveCurrentPage(),
                options: [
                    'path' => request()->url(),
                    'query' => request()->query(),
                ],
            );

        return view('tools.launch-readiness.history', $this->pageData->merge([
            'history' => $history,
            'query' => $query,
            'sort' => $sort,
            'viewMode' => $viewMode,
            'filter' => $filter,
            'filters' => $filters,
            'perPage' => $perPage,
            'allowedPerPage' => $allowedPerPage,
            'toolTablesReady' => $this->toolTablesReady(),
        ]));
    }

    private function ensureDailyLimit(?ToolUser $toolUser, ?string $guestHash): void
    {
        if ($toolUser?->isAdmin()) {
            return;
        }

        $query = ToolScan::query()
            ->where('tool_key', ToolSettings::LAUNCH_READINESS_KEY)
            ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()]);

        if ($toolUser) {
            $query->where('tool_user_id', $toolUser->id);
        } else {
            $query->where('guest_hash', $guestHash);
        }

        if ($query->count() >= config('launch_readiness.daily_limit', 20)) {
            throw ValidationException::withMessages([
                'url' => 'Daily scan limit reached. Please come back tomorrow.',
            ]);
        }
    }

    private function recentHistory()
    {
        if (! $this->toolTablesReady()) {
            return collect();
        }

        $siteKey = static fn (string $table): string => "CASE
            WHEN LOWER({$table}.final_host) LIKE 'www.%' THEN SUBSTR(LOWER({$table}.final_host), 5)
            ELSE COALESCE(NULLIF(LOWER({$table}.final_host), ''), LOWER({$table}.normalized_url))
        END";

        return ToolScan::query()
            ->where('tool_key', ToolSettings::LAUNCH_READINESS_KEY)
            ->where('save_to_history', true)
            ->whereNotIn('status_label', self::INCOMPLETE_SCAN_STATUSES)
            ->whereNotExists(function ($query) use ($siteKey) {
                $query->selectRaw('1')
                    ->from('tool_scans as newer')
                    ->whereColumn('newer.tool_key', 'tool_scans.tool_key')
                    ->where('newer.save_to_history', true)
                    ->whereNotIn('newer.status_label', self::INCOMPLETE_SCAN_STATUSES)
                    ->whereRaw($siteKey('newer').' = '.$siteKey('tool_scans'))
                    ->where(function ($query) {
                        $query->whereColumn('newer.scanned_at', '>', 'tool_scans.scanned_at')
                            ->orWhere(function ($query) {
                                $query->whereColumn('newer.scanned_at', 'tool_scans.scanned_at')
                                    ->whereColumn('newer.id', '>', 'tool_scans.id');
                            });
                    });
            })
            ->latest('scanned_at')
            ->latest('id')
            ->limit(3)
            ->get();
    }

    private function latestHistoryQuery(string $query, string $sort, string $filter)
    {
        $latestScanIds = ToolScan::query()
            ->selectRaw('MAX(id) as id')
            ->where('tool_key', ToolSettings::LAUNCH_READINESS_KEY)
            ->where('save_to_history', true)
            ->when($query !== '', function ($builder) use ($query) {
                $builder->where(function ($nested) use ($query) {
                    $nested->where('submitted_url', 'like', '%'.$query.'%')
                        ->orWhere('normalized_url', 'like', '%'.$query.'%')
                        ->orWhere('final_url', 'like', '%'.$query.'%');
                });
            })
            ->groupBy(DB::raw('LOWER(normalized_url)'));

        $history = ToolScan::query()->whereIn('id', $latestScanIds);

        match ($filter) {
            'high' => $history->where('launch_score', '>=', 90),
            'medium' => $history->whereBetween('launch_score', [70, 89]),
            'low' => $history->where('launch_score', '<', 70),
            'errors' => $history->where('failed_checks', '>', 0),
            default => null,
        };

        if ($sort === 'score') {
            $history->orderByDesc('launch_score');
        }

        return $history
            ->latest('scanned_at')
            ->latest('id');
    }

    private function toolTablesReady(): bool
    {
        return Schema::hasTable('tool_scans')
            && Schema::hasTable('tool_users')
            && Schema::hasTable('tool_auth_magic_links');
    }
}
