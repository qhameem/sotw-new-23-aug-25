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
        ->assertDontSee('class="weekly-leaders"', false);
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

    $leaders = \App\Support\WeeklyDiscovery::leaders(3);
    expect($leaders->modelKeys())->toBe([$first->id, $second->id])
        ->and($leaders->pluck('trending_clicks')->all())->toBe([3, 2]);

    $this->get(route('home'))->assertOk()
        ->assertSeeInOrder(['Outbound clicks, last 3 days', 'Daily leader', 'Daily runner up'], false)
        ->assertSee('Outbound clicks, today')
        ->assertSee('Outbound clicks, last 7 days')
        ->assertDontSee('Trending this week');

    $this->travelTo(today()->addDays(3));
    expect(\App\Support\WeeklyDiscovery::leaders(3))->toBeEmpty();
});

test('trending compares calendar periods and shares ranks for equal counts', function () {
    $products = Product::factory()->count(5)->create();
    $metrics = app(ProductMetricsService::class);
    foreach ($products as $product) {
        $metrics->recordOutboundClick($product);
    }
    $metrics->recordOutboundClick($products[0]);
    $metrics->recordOutboundClick($products[0], today()->subDay());
    $metrics->recordOutboundClick($products[1], today()->subDay());
    $metrics->recordOutboundClick($products[1], today()->subDay());

    $leaders = \App\Support\WeeklyDiscovery::leaders(1);
    expect($leaders->pluck('rank_label')->all())->toBe(['1', '=2', '=2', '=2', '=2'])
        ->and($leaders->first()->click_change)->toEqual(100)
        ->and($leaders->find($products[1]->id)->click_change)->toEqual(-50)
        ->and($leaders->find($products[2]->id)->click_change)->toBeNull()
        ->and($leaders->last()->click_share)->toEqual(50);

    $this->get(route('home'))->assertOk()->assertSee('View top 5');
});
