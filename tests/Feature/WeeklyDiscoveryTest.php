<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Type;
use App\Services\BadgeService;
use App\Services\ProductMetricsService;

test('homepage links the launch introduction to the pricing steps', function () {
    $this->get(route('home'))->assertOk()
        ->assertSeeInOrder(['Launch your software for free.', 'Upgrade for a guaranteed permanent listing and a dofollow backlink.', route('pricing').'#launch-steps', 'How it works'], false);
});

test('next open slot follows the earliest eligible badge launch across years', function () {
    $this->travelTo(now('UTC')->setDate(2026, 12, 1)->startOfDay());
    $this->partialMock(BadgeService::class)->shouldReceive('getEarliestBadgeLaunchDate')
        ->andReturn(\Carbon\Carbon::parse('2026-12-28 07:00:00', 'UTC'));

    $this->get(route('home'))->assertOk()
        ->assertSeeTextInOrder(['Next open slot', 'Dec 28 – Jan 3', '2026–2027']);
});

test('weekly discovery exposes pricing, platform and software filters from assigned categories', function () {
    $product = Product::factory()->create(['name' => 'Weekly example']);
    foreach (['Software' => 'Design', 'Pricing' => 'Freemium', 'Platform' => 'Browser'] as $type => $name) {
        $category = Category::create(['name' => $name, 'slug' => strtolower($name), 'description' => $name]);
        $category->types()->attach(Type::firstOrCreate(['name' => $type], ['description' => $type]));
        $product->categories()->attach($category);
    }

    $this->get(route('home'))->assertOk()
        ->assertSeeInOrder([
            '<section class="weekly-panel weekly-launch">',
            'Launch your product free',
            route('products.create'),
            '/tools/launch-readiness-checker',
            route('about').'#how-rankings-work',
            '</section>',
        ], false)
        ->assertSeeInOrder(['data-price="freemium"', '>Freemium</span>'], false)
        ->assertSee('Design · Freemium')
        ->assertDontSee('class="weekly-save"', false)
        ->assertSee('class="product-visit-link weekly-visit"', false)
        ->assertSee(route('products.click', ['product' => $product->slug, 'surface' => 'product_list']))
        ->assertSee('aria-label="Filter by category"', false)
        ->assertDontSee('class="weekly-compare"', false)
        ->assertDontSee('class="weekly-filters"', false)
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
        ->assertDontSee('Outbound clicks, today')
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
});

test('sidebar ranks three products by clicks in the previous Monday to Sunday week', function () {
    $this->travelTo(now()->setDate(2027, 1, 6)->startOfDay());
    $monday = today()->startOfWeek(\Carbon\Carbon::MONDAY);
    $products = Product::factory()->count(5)->create(['published_at' => $monday->copy()->subWeeks(2)]);
    $products[0]->update(['logo' => 'https://example.com/logos/leader.png']);
    $metrics = app(ProductMetricsService::class);
    foreach ([4, 3, 2, 1] as $index => $count) {
        for ($i = 0; $i < $count; $i++) {
            $metrics->recordOutboundClick($products[$index], $monday->copy()->subWeek());
        }
    }
    $metrics->recordOutboundClick($products[0], $monday->copy()->subSecond());
    foreach ([$monday, $monday->copy()->subDays(8)] as $outside) {
        $metrics->recordOutboundClick($products[4], $outside);
    }

    $html = $this->get(route('home'))->assertOk()
        ->assertSeeInOrder([
            "Last week's top 3", 'logos/leader.png', e($products[0]->name), '5 clicks',
            e($products[1]->name), '3 clicks', e($products[2]->name), '2 clicks',
        ], false)
        ->assertDontSee('Trending · last 3 days')
        ->getContent();
    expect(substr_count($html, 'class="weekly-leader"'))->toBe(3);
});

test('weekly rankings discard repeated IDs before assigning ranks', function () {
    $ids = Product::factory()->count(6)->create()->modelKeys();
    $this->partialMock(\App\Services\ProductRankingService::class)
        ->shouldReceive('organicWeekProductIds')->andReturn(collect([$ids[0], ...$ids]));

    $response = $this->get(route('home'))->assertOk();
    $html = $response->getContent();
    preg_match_all('/class="weekly-rank">(\d+)</', $html, $matches);
    expect($matches[1])->toBe(['1', '2', '3', '4', '5', '6']);
    $response->assertSee('placeholder="name@example.com"', false);
});

test('promoted weekly products keep their tracking surface and internal detail link', function () {
    $product = Product::factory()->create(['is_promoted' => true, 'promoted_position' => 1]);
    Product::factory()->create();

    $this->get(route('home'))->assertOk()
        ->assertSee(route('products.show', $product->slug))
        ->assertSee(route('products.click', ['product' => $product->slug, 'surface' => 'promoted_listing_card']));
});

test('directory headers show notifications to signed-in users and approval counts only to admins', function () {
    $product = Product::factory()->create();
    Product::factory()->create(['approved' => false, 'is_published' => false]);
    Product::factory()->count(2)->create([
        'approved' => true, 'is_published' => false, 'published_at' => now()->addMonth(),
        'submission_type' => 'badge', 'badge_verified' => true,
    ]);
    $member = \App\Models\User::factory()->create();
    $admin = \App\Models\User::factory()->create();
    $admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin'));

    foreach ([route('home'), route('products.show', $product)] as $url) {
        auth()->logout();
        $this->get($url)->assertOk()->assertDontSee('id="notification-bell-app"', false)
            ->assertDontSee('class="weekly-pending"', false);
        $this->actingAs($member)->get($url)->assertOk()
            ->assertSeeInOrder(['id="notification-bell-app"', 'aria-label="Account menu"'], false)
            ->assertDontSee('class="weekly-pending"', false);
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSeeInOrder(['class="weekly-pending"', 'aria-label="1 pending products, 2 scheduled products"', 'id="notification-bell-app"', 'aria-label="Account menu"'], false);
    }
});

test('home and product statistics link the rating attribution separately from the totals', function () {
    $product = Product::factory()->create();
    $this->mock(\App\Services\DomainRatingService::class)
        ->shouldReceive('get')->andReturn(37);

    foreach ([route('home'), route('products.show', $product)] as $url) {
        $this->get($url)->assertOk()->assertSeeInOrder([
            'stroke-dasharray="37 100"', 'Domain Rating</span> by ',
            'href="https://ahrefs.com/" target="_blank" rel="nofollow noopener">Ahrefs</a>',
            'class="weekly-totals" href="'.route('stats').'"',
        ], false);
    }
});
