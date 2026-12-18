<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Seo\SearchConsoleImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

class SeoOpportunityController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'days' => 'sometimes|in:28,90,365',
            'tab' => 'sometimes|in:all,zero,missing,empty,google',
            'q' => 'nullable|string|max:100',
            'sort' => 'sometimes|in:searches,impressions,clicks,zeros,recent',
        ]);
        $days = (int) ($filters['days'] ?? 365);
        $tab = $filters['tab'] ?? 'all';
        $sort = $filters['sort'] ?? ($tab === 'google' ? 'impressions' : 'searches');
        $logs = DB::table('search_logs')->where('source', 'global_search_modal')
            ->whereNotNull('seo_term')->where('created_at', '>=', now()->subDays($days))
            ->groupBy('seo_term')
            ->selectRaw('seo_term as term, COUNT(*) as searches, COUNT(result_count) as measured,
                SUM(CASE WHEN result_count = 0 THEN 1 ELSE 0 END) as zeros, MAX(created_at) as recent');
        $base = DB::query()->fromSub($logs, 'l')
            ->leftJoin('seo_catalog_checks as c', 'c.term', '=', 'l.term');
        $stats = (clone $base)->selectRaw('COUNT(*) as terms, SUM(l.zeros) as zero_events,
            SUM(l.measured) as measured, SUM(l.searches) as searches,
            SUM(CASE WHEN l.zeros > 0 THEN 1 ELSE 0 END) as zero_terms,
            SUM(CASE WHEN c.has_results = 0 THEN 1 ELSE 0 END) as empty_terms,
            SUM(c.missing_product) as missing, COUNT(c.term) as checked')->first();
        $snapshot = DB::table('seo_search_imports')->latest('id')->first();
        $data = $tab === 'google'
            ? DB::table('seo_search_queries as g')->leftJoinSub($logs, 'l', 'l.term', '=', 'g.term')
                ->leftJoin('seo_catalog_checks as c', 'c.term', '=', 'l.term')
            : $base->leftJoin('seo_search_queries as g', 'g.term', '=', 'l.term');
        $term = $tab === 'google' ? 'g.term' : 'l.term';
        $rows = $data->select(["$term as term", 'l.searches', 'l.measured', 'l.zeros', 'l.recent',
            'c.has_results', 'c.checked_at', 'c.missing_product', 'g.impressions', 'g.clicks', 'g.position'])
            ->when($tab === 'zero', fn ($q) => $q->where('l.zeros', '>', 0))
            ->when($tab === 'missing', fn ($q) => $q->where('c.missing_product', true))
            ->when($tab === 'empty', fn ($q) => $q->where('c.has_results', false))
            ->when($filters['q'] ?? null, fn ($q, $value) => $q->where($term, 'like', '%'.mb_strtolower($value).'%'))
            ->orderByDesc($sort)->orderBy($term)->paginate(25)->withQueryString();

        return view('admin.seo-opportunities', compact('rows', 'stats', 'snapshot', 'days', 'tab', 'sort'));
    }

    public function import(Request $request, SearchConsoleImport $import): RedirectResponse
    {
        $data = $request->validate([
            'csv' => 'required|file|max:5120',
            'start' => 'required|date_format:Y-m-d|before_or_equal:end',
            'end' => 'required|date_format:Y-m-d|before_or_equal:today',
        ]);
        try {
            $count = $import->csv($data['csv']->getRealPath(), $data['start'], $data['end']);
        } catch (InvalidArgumentException $error) {
            return back()->withErrors(['csv' => $error->getMessage()]);
        }

        return to_route('admin.seo-opportunities.index', ['tab' => 'google'])->with('imported', $count);
    }
}
