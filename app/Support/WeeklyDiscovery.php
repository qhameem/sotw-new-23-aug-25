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

    public static function dailyLeaders(): Collection
    {
        return Product::query()
            ->approvedAndPublished()
            ->where('is_promoted', false)
            ->join('product_daily_clicks as daily', 'daily.product_id', '=', 'products.id')
            ->where('daily.click_date', today()->toDateString())
            ->orderByDesc('daily.clicks')
            ->orderByDesc('daily.product_id')
            ->limit(4)
            ->get(['products.*', 'daily.clicks as today_clicks']);
    }
}
