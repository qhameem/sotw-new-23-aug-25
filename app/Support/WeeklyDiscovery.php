<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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

    public const PERIODS = [1 => 'Today', 3 => '3d', 7 => '7d'];

    public static function trendingSnapshot(): array
    {
        return Cache::remember('homepage.trending.v1.'.today()->toDateString(), 300, fn () => [
            'at' => now(),
            'lists' => collect(self::PERIODS)->map(fn ($label, $days) => self::leaders($days)),
        ]);
    }

    public static function leaders(int $days): Collection
    {
        $today = today();
        $start = $today->copy()->subDays($days - 1)->toDateString();
        $totals = DB::table('product_daily_clicks')
            ->select('product_id')
            ->selectRaw('SUM(CASE WHEN click_date >= ? THEN clicks ELSE 0 END) as trending_clicks', [$start])
            ->selectRaw('SUM(CASE WHEN click_date < ? THEN clicks ELSE 0 END) as previous_clicks', [$start])
            ->whereBetween('click_date', [$today->copy()->subDays(2 * $days - 1)->toDateString(), $today->toDateString()])
            ->groupBy('product_id');

        $leaders = Product::query()
            ->approvedAndPublished()
            ->where('is_promoted', false)
            ->joinSub($totals, 'totals', 'totals.product_id', '=', 'products.id')
            ->where('totals.trending_clicks', '>', 0)
            ->orderByDesc('totals.trending_clicks')
            ->orderByDesc('products.id')
            ->limit(10)
            ->with('categories.types')
            ->get(['products.*', 'totals.trending_clicks', 'totals.previous_clicks']);

        $counts = $leaders->pluck('trending_clicks');

        return $leaders->each(function (Product $tool) use ($counts) {
            $clicks = $tool->trending_clicks;
            $previous = $tool->previous_clicks;
            $tool->rank_label = ($counts->duplicates()->contains($clicks) ? '=' : '').($counts->search($clicks) + 1);
            $tool->click_share = round(100 * $clicks / $counts->first(), 2);
            $tool->click_change = $previous > 0 ? round(100 * ($clicks - $previous) / $previous) : null;
        });
    }
}
