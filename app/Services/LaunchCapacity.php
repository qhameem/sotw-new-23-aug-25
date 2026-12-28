<?php

namespace App\Services;

use App\Models\PaidSubmissionCheckout;
use App\Models\Product;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class LaunchCapacity
{
    public static function limit(): int
    {
        $settings = Storage::disk('local')->json('settings.json');

        return max(0, (int) ($settings['weekly_launch_limit'] ?? 0));
    }

    public static function calendar(): array
    {
        $first = app(BadgeService::class)->getEarliestBadgeLaunchDate()->copy()->startOfWeek(Carbon::MONDAY);
        $today = now('UTC')->startOfDay();
        $last = $today->copy()->addDays(365);
        $full = self::fullWeeks($first, $last->copy()->addWeek());
        $next = $first->copy();
        while ($next->lte($last) && isset($full[$next->toDateString()])) {
            $next->addWeek();
        }

        return [
            'first' => $first->toDateString(),
            'today' => $today->toDateString(),
            'full' => array_keys($full),
            'next' => $next->lte($last) ? $next->toDateString() : null,
        ];
    }

    private static function fullWeeks(CarbonInterface $start, CarbonInterface $end, ?int $excludeProduct = null): array
    {
        $limit = self::limit();
        if (! $limit) {
            return [];
        }

        $products = Product::query()->where('approved', true)
            ->when($excludeProduct, fn ($query) => $query->whereKeyNot($excludeProduct))
            ->where('published_at', '>=', $start)->where('published_at', '<', $end)
            ->selectRaw('DATE(published_at) as launch_day, COUNT(*) as total')
            ->groupByRaw('DATE(published_at)')->toBase();

        $holds = PaidSubmissionCheckout::query()->whereNull('product_id')
            ->where('schedule_date', '>=', $start->toDateString())->where('schedule_date', '<', $end->toDateString())
            ->where(function ($query) {
                $query->where('status', 'paid')->orWhere(function ($active) {
                    $active->whereIn('status', ['pending', 'checkout_created'])
                        ->where('created_at', '>', now()->subDay());
                });
            })
            ->selectRaw('schedule_date as launch_day, COUNT(*) as total')
            ->groupBy('schedule_date')->toBase();

        $counts = [];
        foreach ($products->unionAll($holds)->get() as $row) {
            $week = Carbon::parse($row->launch_day, 'UTC')->startOfWeek(Carbon::MONDAY)->toDateString();
            $counts[$week] = ($counts[$week] ?? 0) + $row->total;
        }

        return array_filter($counts, fn ($count) => $count >= $limit);
    }

    public static function book(?CarbonInterface $date, string $field, Closure $save, ?int $excludeProduct = null): mixed
    {
        if (! $date || ! self::limit()) {
            return DB::transaction($save);
        }

        $week = $date->copy()->utc()->startOfWeek(Carbon::MONDAY);

        return Cache::lock('launch-week:'.$week->toDateString(), 60)->block(5, function () use ($week, $field, $save, $excludeProduct) {
            if (self::fullWeeks($week, $week->copy()->addWeek(), $excludeProduct)) {
                throw ValidationException::withMessages([$field => 'This launch week is full. Choose another week.']);
            }

            return DB::transaction($save);
        });
    }
}
