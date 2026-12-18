<?php

namespace App\Services\Seo;

use App\Models\Product;
use App\Services\CatalogSearch;
use Illuminate\Support\Facades\DB;

class CatalogChecks
{
    public function __construct(private CatalogSearch $catalog) {}

    public function refresh(): int
    {
        $logs = DB::table('search_logs')->where('source', 'global_search_modal')
            ->where('created_at', '>=', now()->subYear());
        (clone $logs)->whereNull('seo_term')->select('id', 'search_term', 'user_agent')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $term = SearchTerm::normalize($row->search_term, $row->user_agent);
                    if ($term !== null) {
                        DB::table('search_logs')->where('id', $row->id)->update(['seo_term' => $term]);
                    }
                }
            });

        $terms = $logs->whereNotNull('seo_term')
            ->leftJoin('seo_catalog_checks as c', 'c.term', '=', 'search_logs.seo_term')
            ->groupBy('seo_term')->orderByRaw('MIN(c.checked_at) asc, COUNT(*) desc')
            ->limit(500)->pluck('seo_term');
        if ($terms->isEmpty()) {
            return 0;
        }

        $names = [];
        foreach (Product::query()->select('id', 'name', 'slug', 'link')->lazyById(500) as $product) {
            $host = preg_replace('/^www\./i', '', (string) parse_url(str_contains((string) $product->link, '://') ? $product->link : '//'.$product->link, PHP_URL_HOST));
            foreach ([$product->name, $product->slug, $host, explode('.', $host)[0]] as $value) {
                $names[SearchTerm::productKey((string) $value)] = true;
            }
        }

        $terms->chunk(50)->each(function ($chunk) use ($names) {
            $checks = [];
            foreach ($chunk as $term) {
                $domain = preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,}$/D', $term);
                $key = SearchTerm::productKey(preg_replace('/^www\./', '', $term));
                $hasResults = $this->catalog->hasResults($term);
                $checks[] = [
                    'term' => $term,
                    'has_results' => $hasResults,
                    'missing_product' => ! isset($names[$key]) && ($domain || (! $hasResults && ! str_contains($term, ' ') && mb_strlen($key) >= 4)),
                    'checked_at' => now(),
                ];
            }
            DB::table('seo_catalog_checks')->upsert($checks, ['term']);
        });

        return $terms->count();
    }
}
