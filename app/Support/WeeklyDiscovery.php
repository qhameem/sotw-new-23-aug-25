<?php

namespace App\Support;

use App\Models\Product;
use Carbon\Carbon;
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

    public static function lastWeekTopThree(): Collection
    {
        $end = today()->startOfWeek(Carbon::MONDAY);
        $start = $end->copy()->subWeek()->toDateString();

        return Cache::remember('homepage.last-week.top-three.'.$start, 300, function () use ($start, $end) {
            $totals = DB::table('product_daily_clicks')
                ->selectRaw('product_id, SUM(clicks) as weekly_clicks')
                ->where('click_date', '>=', $start)
                ->where('click_date', '<', $end->toDateString())
                ->groupBy('product_id');

            return Product::query()
                ->approvedAndPublished()
                ->where('is_promoted', false)
                ->joinSub($totals, 'totals', 'totals.product_id', '=', 'products.id')
                ->where('totals.weekly_clicks', '>', 0)
                ->orderByDesc('totals.weekly_clicks')
                ->orderByDesc('products.id')
                ->limit(3)
                ->get(['products.*', 'totals.weekly_clicks']);
        });
    }

    public static function changes(Collection $ids): Collection
    {
        return self::clickTotals(3)->whereIn('product_id', $ids)->get()
            ->mapWithKeys(fn ($row) => [$row->product_id => self::change($row)]);
    }

    private static function change(object $row): ?float
    {
        return $row->previous_clicks > 0
            ? round(100 * ($row->trending_clicks - $row->previous_clicks) / $row->previous_clicks)
            : null;
    }

    private static function clickTotals(int $days): \Illuminate\Database\Query\Builder
    {
        $today = today();
        $start = $today->copy()->subDays($days - 1)->toDateString();

        return DB::table('product_daily_clicks')
            ->select('product_id')
            ->selectRaw('SUM(CASE WHEN click_date >= ? THEN clicks ELSE 0 END) as trending_clicks', [$start])
            ->selectRaw('SUM(CASE WHEN click_date < ? THEN clicks ELSE 0 END) as previous_clicks', [$start])
            ->whereBetween('click_date', [$today->copy()->subDays(2 * $days - 1)->toDateString(), $today->toDateString()])
            ->groupBy('product_id');
    }

    public static function leaders(int $days): Collection
    {
        $totals = self::clickTotals($days);
        $leaders = Product::query()
            ->approvedAndPublished()
            ->where('is_promoted', false)
            ->joinSub($totals, 'totals', 'totals.product_id', '=', 'products.id')
            ->where('totals.trending_clicks', '>', 0)
            ->orderByDesc('totals.trending_clicks')
            ->orderByDesc('products.id')
            ->limit(10)
            ->get(['products.*', 'totals.trending_clicks', 'totals.previous_clicks']);

        $counts = $leaders->pluck('trending_clicks');

        return $leaders->each(function (Product $tool) use ($counts) {
            $clicks = $tool->trending_clicks;
            $tool->rank_label = ($counts->duplicates()->contains($clicks) ? '=' : '').($counts->search($clicks) + 1);
            $tool->click_share = round(100 * $clicks / $counts->first(), 2);
            $tool->click_change = self::change($tool);
        });
    }
}
