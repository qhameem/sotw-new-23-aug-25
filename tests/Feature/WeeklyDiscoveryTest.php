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
        ->assertDontSee('Trending this week');
});

test('weekly leaders use real weekly outbound clicks', function () {
    $product = Product::factory()->create(['name' => 'Weekly leader']);
    app(ProductMetricsService::class)->recordOutboundClick($product, now());

    $this->get(route('home'))->assertOk()
        ->assertSeeInOrder(['Trending this week', 'Weekly leader', 'weekly-meter']);
});
