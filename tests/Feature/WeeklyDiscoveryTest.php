<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Type;
use App\Services\ProductMetricsService;

test('weekly discovery exposes pricing, platform and software filters from assigned categories', function () {
    $product = Product::factory()->create(['name' => 'Weekly example']);
    foreach (['Software' => 'Design', 'Pricing' => 'Freemium', 'Platform' => 'Browser'] as $type => $name) {
        $category = Category::create(['name' => $name, 'slug' => strtolower($name), 'description' => $name]);
        $category->types()->attach(Type::firstOrCreate(['name' => $type], ['description' => $type]));
        $product->categories()->attach($category);
    }

    $this->get(route('home'))->assertOk()
        ->assertSee('data-price="freemium"', false)
        ->assertSee('aria-label="Save Weekly example"', false)
        ->assertSee('aria-label="Compare Weekly example"', false)
        ->assertSee('{"category":["Design"],"pricing":["Freemium"],"platform":["Browser"]}')
        ->assertDontSee('Trending in the last 3 days');
});

test('homepage leaders rank outbound clicks over three calendar days', function () {
    $this->travelTo(now()->startOfDay()->addHour());
    $first = Product::factory()->create(['name' => 'Daily leader']);
    $second = Product::factory()->create(['name' => 'Daily runner up']);
    $expired = Product::factory()->create();
    $metrics = app(ProductMetricsService::class);
    $metrics->recordOutboundClick($expired, today()->subDays(2)->subSecond());
    $metrics->recordOutboundClick($second, today()->subSecond());
    $metrics->recordOutboundClick($second, today());
    $metrics->recordOutboundClick($first, today()->subDays(2));
    $metrics->recordOutboundClick($first);

    $metrics->recordOutboundClick($first, today()->subDay());

    $leaders = \App\Support\WeeklyDiscovery::threeDayLeaders();
    expect($leaders->modelKeys())->toBe([$first->id, $second->id])
        ->and($leaders->pluck('trending_clicks')->all())->toBe([3, 2]);

    $this->get(route('home'))->assertOk()
        ->assertSeeInOrder(['Trending in the last 3 days', 'Daily leader', '<svg', 'Daily runner up', '<svg'], false)
        ->assertDontSee('weekly-meter')
        ->assertDontSee('Trending this week');

    $this->travelTo(today()->addDays(3));
    expect(\App\Support\WeeklyDiscovery::threeDayLeaders())->toBeEmpty();
});
