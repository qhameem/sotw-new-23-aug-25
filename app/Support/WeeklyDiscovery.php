<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;

final class WeeklyDiscovery
{
    public static function facets(Product $product): array
    {
        $facets = ['category' => [], 'pricing' => [], 'platform' => []];

        foreach ($product->categories as $category) {
            $types = $category->types->pluck('name');
            $key = match (true) {
                $types->contains('Pricing') => 'pricing',
                $types->contains('Platform'),
                in_array(strtolower($category->name), CategoryTypeRegistry::platformCategoryNames(), true) => 'platform',
                $types->isEmpty(),
                $types->intersect(CategoryTypeRegistry::namesFor(CategoryTypeRegistry::SOFTWARE))->isNotEmpty() => 'category',
                default => null,
            };
            if ($key) {
                $facets[$key][] = $category->name;
            }
        }

        if (! $facets['pricing'] && filled($product->pricing_type)) {
            $facets['pricing'][] = ucfirst($product->pricing_type);
        }

        return $facets;
    }

    public static function threeDayLeaders(): Collection
    {
        $today = today();
        $totals = \Illuminate\Support\Facades\DB::table('product_daily_clicks')
            ->select('product_id')
            ->selectRaw('SUM(clicks) as trending_clicks')
            ->whereBetween('click_date', [$today->copy()->subDays(2)->toDateString(), $today->toDateString()])
            ->groupBy('product_id');

        return Product::query()
            ->approvedAndPublished()
            ->where('is_promoted', false)
            ->joinSub($totals, 'totals', 'totals.product_id', '=', 'products.id')
            ->orderByDesc('totals.trending_clicks')
            ->orderByDesc('products.id')
            ->limit(4)
            ->get(['products.*', 'totals.trending_clicks']);
    }
}
