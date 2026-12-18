<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Support\ProductLogo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogSearch
{
    public function searchProducts(string $query)
    {
        $loweredQuery = Str::lower($query);
        $startsWithQuery = $loweredQuery.'%';
        $containsQuery = '%'.$loweredQuery.'%';
        $fullTextQuery = $this->toBooleanFullTextQuery($query);
        $driver = DB::connection()->getDriverName();

        $products = $this->products($query)
            ->select(['id', 'name', 'slug', 'tagline', 'logo', 'link', 'votes_count'])
            ->selectRaw(
                'CASE
                    WHEN LOWER(name) = ? THEN 300
                    WHEN LOWER(name) LIKE ? THEN 220
                    WHEN LOWER(tagline) LIKE ? THEN 140
                    WHEN LOWER(description) LIKE ? THEN 80
                    ELSE 0
                END AS relevance_score',
                [$loweredQuery, $startsWithQuery, $containsQuery, $containsQuery]
            )
            ->when(
                $fullTextQuery !== null && in_array($driver, ['mysql', 'mariadb'], true),
                fn ($builder) => $builder->selectRaw(
                    'MATCH(name, tagline, description) AGAINST (? IN BOOLEAN MODE) AS fulltext_score',
                    [$fullTextQuery]
                ),
                fn ($builder) => $builder->selectRaw('0 AS fulltext_score')
            )
            ->orderByDesc('relevance_score')
            ->orderByDesc('fulltext_score')
            ->orderByDesc('votes_count')
            ->limit(6)
            ->get();

        return $products->map(fn (Product $product) => [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'tagline' => $product->tagline,
            'logo_url' => $product->logo_url,
            'fallback_logo_url' => ProductLogo::fallbackUrl($product),
            'url' => route('products.show', ['product' => $product->slug]),
        ])->values();
    }

    public function searchCategories(string $query)
    {
        $loweredQuery = Str::lower($query);
        $startsWithQuery = $loweredQuery.'%';
        $containsQuery = '%'.$loweredQuery.'%';

        return $this->categories($query)
            ->select(['id', 'name', 'slug', 'legacy_page_type'])
            ->with('types:id,name')
            ->selectRaw(
                'CASE
                    WHEN LOWER(name) = ? THEN 220
                    WHEN LOWER(name) LIKE ? THEN 160
                    WHEN LOWER(description) LIKE ? THEN 60
                    ELSE 0
                END AS relevance_score',
                [$loweredQuery, $startsWithQuery, $containsQuery]
            )
            ->orderByDesc('relevance_score')
            ->limit(4)
            ->get()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'url' => $category->publicUrl(),
            ])
            ->values();
    }

    public function hasResults(string $query): bool
    {
        return $this->products($query)->exists() || $this->categories($query)->exists();
    }

    private function products(string $query): \Illuminate\Database\Eloquent\Builder
    {
        $likeQuery = '%'.$query.'%';
        $fullTextQuery = $this->toBooleanFullTextQuery($query);
        $driver = DB::connection()->getDriverName();

        return Product::query()
            ->where('approved', true)
            ->where('is_published', true)
            ->where(function ($builder) use ($likeQuery, $fullTextQuery, $driver) {
                $builder->where('name', 'like', $likeQuery)
                    ->orWhere('tagline', 'like', $likeQuery)
                    ->orWhere('description', 'like', $likeQuery);

                if ($fullTextQuery !== null && in_array($driver, ['mysql', 'mariadb'], true)) {
                    $builder->orWhereFullText(['name', 'tagline', 'description'], $fullTextQuery, ['mode' => 'boolean']);
                }
            });
    }

    private function categories(string $query): \Illuminate\Database\Eloquent\Builder
    {
        $likeQuery = '%'.$query.'%';

        return Category::query()
            ->where(function ($builder) use ($likeQuery) {
                $builder->where('name', 'like', $likeQuery)
                    ->orWhere('description', 'like', $likeQuery);
            });
    }

    private function toBooleanFullTextQuery(string $query): ?string
    {
        $terms = collect(preg_split('/\s+/', trim($query)) ?: [])
            ->map(fn (string $term) => preg_replace('/[+<>()~*@"-]/u', '', $term))
            ->filter(fn (string $term) => Str::length($term) >= 2)
            ->take(5)
            ->map(fn (string $term) => '+'.$term.'*')
            ->values();

        return $terms->isEmpty() ? null : $terms->implode(' ');
    }
}
