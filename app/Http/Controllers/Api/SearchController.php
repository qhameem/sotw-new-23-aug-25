<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CatalogSearch;
use App\Services\GlobalSearchService;
use App\Services\SearchTrackingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SearchController extends Controller
{
    public function __construct(private CatalogSearch $catalog) {}

    public function search(Request $request)
    {
        return response()->json([
            'query' => $this->extractQuery($request),
            ...$this->buildResults($request),
        ]);
    }

    public function sidebarSearch(Request $request)
    {
        return $this->search($request);
    }

    public function defaults(GlobalSearchService $globalSearchService)
    {
        return response()->json([
            'products' => $globalSearchService->getPopularProducts(),
            'categories' => $globalSearchService->getPopularCategories(),
        ]);
    }

    public function log(Request $request, SearchTrackingService $searchTrackingService)
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:255'],
            'result_count' => ['nullable', 'integer', 'between:0,10'],
            'source' => ['nullable', 'string', 'max:50'],
        ]);

        $searchTrackingService->track(
            $request,
            $validated['query'],
            (string) ($validated['source'] ?? 'global_search_modal')
        );

        return response()->json([
            'tracked' => true,
        ]);
    }

    private function buildResults(Request $request): array
    {
        $query = $this->extractQuery($request);

        if (Str::length($query) < 2) {
            return [
                'products' => [],
                'categories' => [],
            ];
        }

        return [
            'products' => $this->catalog->searchProducts($query),
            'categories' => $this->catalog->searchCategories($query),
        ];
    }

    private function extractQuery(Request $request): string
    {
        return trim((string) ($request->input('query')
            ?? $request->input('q')
            ?? $request->input('term')
            ?? ''));
    }
}
