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

    public static function leaders(Collection $products): Collection
    {
        return $products->reject(fn ($product) => $product->is_promoted)
            ->map(fn ($product) => [
                'product' => $product,
                'clicks' => (int) ($product->weekStats->first()?->outbound_clicks ?? 0),
            ])
            ->where('clicks', '>', 0)->sortByDesc('clicks')->take(4);
    }
}
