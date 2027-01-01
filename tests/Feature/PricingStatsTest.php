<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductWeekStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PricingStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pricing_counts_only_public_product_clicks_in_four_complete_weeks(): void
    {
        $this->travelTo(Carbon::parse('2026-01-07 12:00'));
        $product = Product::factory()->create(['outbound_clicks_count' => 381234]);
        $hidden = Product::factory()->create(['approved' => false]);
        foreach ([0 => 900, 1 => 2345, 3 => 5000, 4 => 5000, 5 => 100] as $offset => $clicks) {
            ProductWeekStat::create([
                'product_id' => $product->id,
                'week_start' => now()->startOfWeek(Carbon::MONDAY)->subWeeks($offset)->toDateString(),
                'outbound_clicks' => $clicks,
            ]);
        }
        ProductWeekStat::create([
            'product_id' => $hidden->id,
            'week_start' => '2025-12-29',
            'outbound_clicks' => 200,
        ]);

        $this->get(route('pricing'))->assertOk()
            ->assertSee(route('stats').'#weekly-clicks')
            ->assertSeeTextInOrder(['Outbound clicks in the last 4 complete weeks', '12,345', 'Lifetime product clicks', '381K+']);

        $this->get(route('stats'))->assertOk()
            ->assertSee('id="weekly-clicks"', false)
            ->assertViewHas('weekly', fn ($weekly) => $weekly->slice(-5, 4)->sum('clicks') === 12345);
    }
}
