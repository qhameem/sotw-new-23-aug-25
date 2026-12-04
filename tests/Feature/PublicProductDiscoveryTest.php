<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\ProductMetricsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicProductDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function the_homepage_contains_a_direct_internal_link_to_each_product_detail_page()
    {
        $product = Product::factory()->create([
            'name' => 'Indexable Product',
            'slug' => 'indexable-product',
            'published_at' => now(),
            'votes_count' => 1,
            'impressions' => 0,
        ]);

        $html = view('partials.products_list', [
            'regularProducts' => collect([$product]),
            'promotedProducts' => collect(),
        ])->render();

        $this->assertStringContainsString(route('products.show', $product->slug), $html);
        $this->assertStringContainsString('"@type": "ItemList"', $html);
    }

    /** @test */
    public function week_archive_pages_render_direct_html_links_to_other_active_weeks()
    {
        $olderWeekStart = now()->copy()->subWeeks(2)->startOfWeek(Carbon::MONDAY);
        $selectedWeekStart = now()->copy()->subWeek()->startOfWeek(Carbon::MONDAY);

        Product::factory()->create([
            'slug' => 'older-week-product',
            'published_at' => $olderWeekStart->copy()->addDay(),
            'votes_count' => 1,
        ]);

        Product::factory()->create([
            'slug' => 'selected-week-product',
            'published_at' => $selectedWeekStart->copy()->addDay(),
            'votes_count' => 1,
        ]);

        $response = $this->get(route('products.byWeek', [
            'year' => $selectedWeekStart->year,
            'week' => $selectedWeekStart->weekOfYear,
        ]));

        $response->assertOk();
        $response->assertSee(route('products.byWeek', [
            'year' => $olderWeekStart->year,
            'week' => $olderWeekStart->weekOfYear,
        ]), false);
    }

    /** @test */
    public function week_archive_pages_show_clicks_recorded_during_the_selected_week()
    {
        $weekStart = now()->subWeeks(2)->startOfWeek(Carbon::MONDAY);
        $product = Product::factory()->create([
            'published_at' => $weekStart,
            'outbound_clicks_count' => 12,
            'impressions' => 100,
        ]);
        $metrics = app(ProductMetricsService::class);
        $metrics->recordOutboundClick($product, $weekStart->copy()->addDays(6));
        $metrics->recordOutboundClick($product, $weekStart->copy()->addWeek());

        $this->get(route('products.byWeek', [
            'year' => $weekStart->isoWeekYear(),
            'week' => $weekStart->isoWeek(),
        ]))
            ->assertOk()
            ->assertSee('1 click</span>', false);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('1 click</span>', false);
    }

    /** @test */
    public function the_homepage_ends_with_links_to_previous_product_weeks()
    {
        $previousUrl = route('products.byWeek', ['year' => 2026, 'week' => 27]);
        $currentUrl = route('products.byWeek', ['year' => 2026, 'week' => 28]);
        $html = view('partials.week_pagination', [
            'weekPagination' => [
                'previous' => ['url' => $previousUrl],
                'weeks' => [
                    ['url' => $previousUrl, 'year' => 2026, 'week' => 27, 'isSelected' => false],
                    ['url' => $currentUrl, 'year' => 2026, 'week' => 28, 'isSelected' => true],
                ],
            ],
        ])->render();

        $this->assertStringContainsString("Check previous week's product", $html);
        $this->assertStringContainsString('aria-label="Product weeks"', $html);
        $this->assertStringContainsString($previousUrl, $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertLessThan(
            strpos($html, "Check previous week's product"),
            strpos($html, 'aria-label="View Week 27 of 2026"')
        );
    }

    /** @test */
    public function week_archive_pages_output_a_self_referencing_canonical_tag()
    {
        $weekStart = now()->copy()->subWeek()->startOfWeek(Carbon::MONDAY);

        Product::factory()->create([
            'slug' => 'canonical-week-product',
            'published_at' => $weekStart->copy()->addDay(),
            'votes_count' => 1,
        ]);

        $response = $this->get(route('products.byWeek', [
            'year' => $weekStart->year,
            'week' => $weekStart->weekOfYear,
        ]));

        $response->assertOk();
        $response->assertSee(
            '<link rel="canonical" href="'.route('products.byWeek', [
                'year' => $weekStart->year,
                'week' => $weekStart->weekOfYear,
            ]).'" />',
            false
        );
    }

    /** @test */
    public function week_archive_pages_output_a_non_empty_meta_description()
    {
        $weekStart = now()->copy()->subWeek()->startOfWeek(Carbon::MONDAY);

        Product::factory()->create([
            'slug' => 'meta-week-product',
            'published_at' => $weekStart->copy()->addDay(),
            'votes_count' => 1,
        ]);

        $response = $this->get(route('products.byWeek', [
            'year' => $weekStart->year,
            'week' => $weekStart->weekOfYear,
        ]));

        $response->assertOk();
        $response->assertSee(
            'Explore the best software from Week '.$weekStart->weekOfYear.' of '.$weekStart->year,
            false
        );
    }

    /** @test */
    public function date_archive_requests_permanently_redirect_to_the_matching_week_archive_url()
    {
        $date = Carbon::parse('2025-08-22');

        $response = $this->get(route('products.byDate', [
            'date' => $date->toDateString(),
        ]));

        $response->assertRedirect(route('products.byWeek', [
            'year' => $date->year,
            'week' => $date->weekOfYear,
        ]));
        $this->assertSame(301, $response->getStatusCode());
    }

    /** @test */
    public function week_archive_requests_before_the_first_published_week_return_a_404()
    {
        Product::factory()->create([
            'slug' => 'current-week-product',
            'published_at' => now()->copy()->subWeek()->startOfWeek(Carbon::MONDAY)->addDay(),
            'votes_count' => 1,
        ]);

        $response = $this->get(route('products.byWeek', [
            'year' => 1999,
            'week' => 46,
        ]));

        $response->assertNotFound();
    }

    /** @test */
    public function week_archive_requests_with_invalid_week_numbers_return_a_404()
    {
        Product::factory()->create([
            'slug' => 'invalid-week-guard-product',
            'published_at' => now()->copy()->subWeek()->startOfWeek(Carbon::MONDAY)->addDay(),
            'votes_count' => 1,
        ]);

        $this->get(route('products.byWeek', [
            'year' => now()->year,
            'week' => 0,
        ]))->assertNotFound();

        $this->get(route('products.byWeek', [
            'year' => now()->year,
            'week' => 54,
        ]))->assertNotFound();
    }

    /** @test */
    public function empty_week_archive_requests_redirect_to_the_last_available_week_url()
    {
        $lastAvailableWeek = now()->copy()->subWeeks(2)->startOfWeek(Carbon::MONDAY);
        $emptyWeek = now()->copy()->subWeek()->startOfWeek(Carbon::MONDAY);

        Product::factory()->create([
            'slug' => 'last-available-week-product',
            'published_at' => $lastAvailableWeek->copy()->addDay(),
            'votes_count' => 1,
        ]);

        $response = $this->get(route('products.byWeek', [
            'year' => $emptyWeek->year,
            'week' => $emptyWeek->weekOfYear,
        ]));

        $response->assertRedirect(route('products.byWeek', [
            'year' => $lastAvailableWeek->year,
            'week' => $lastAvailableWeek->weekOfYear,
        ]));
    }

    /** @test */
    public function viewing_a_product_page_does_not_increment_impressions_on_the_initial_server_response()
    {
        $originalUpdatedAt = Carbon::parse('2026-01-20 09:30:00');
        $product = Product::factory()->create([
            'slug' => 'stable-lastmod-product',
            'updated_at' => $originalUpdatedAt,
            'impressions' => 0,
            'votes_count' => 1,
        ]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $product->refresh();

        $this->assertSame(0, $product->impressions);
        $this->assertSame(1, $product->votes_count);
        $this->assertTrue($product->updated_at->equalTo($originalUpdatedAt));
    }

    /** @test */
    public function product_pages_show_the_launch_date_and_include_date_published_structured_data()
    {
        $publishedAt = Carbon::parse('2026-05-11 04:00:00', 'UTC');
        $product = Product::factory()->create([
            'name' => 'Launch Date Product',
            'slug' => 'launch-date-product',
            'published_at' => $publishedAt,
        ]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $response->assertSee('Launched');
        $response->assertSee('May 11, 2026');
        $response->assertSee('"datePublished": "2026-05-11T04:00:00+00:00"', false);
    }

    /** @test */
    public function product_pages_render_crawlable_previous_and_next_links_for_the_same_week()
    {
        $weekStart = Carbon::parse('2026-05-11 00:00:00', 'UTC');
        $previous = Product::factory()->create([
            'name' => 'Previous Weekly Product',
            'slug' => 'previous-weekly-product',
            'published_at' => $weekStart->copy()->addDays(3),
        ]);
        $current = Product::factory()->create([
            'name' => 'Current Weekly Product',
            'slug' => 'current-weekly-product',
            'published_at' => $weekStart->copy()->addDays(2),
        ]);
        $next = Product::factory()->create([
            'name' => 'Next Weekly Product',
            'slug' => 'next-weekly-product',
            'published_at' => $weekStart->copy()->addDay(),
        ]);
        Product::factory()->create([
            'slug' => 'different-week-product',
            'published_at' => $weekStart->copy()->subDay(),
        ]);

        $response = $this->get(route('products.show', $current->slug));

        $response->assertOk();
        $response->assertSee('href="'.route('products.show', $previous->slug).'"', false);
        $response->assertSee('href="'.route('products.show', $next->slug).'"', false);
        $response->assertSee('aria-label="Previous product: Previous Weekly Product"', false);
        $response->assertSee('aria-label="Next product: Next Weekly Product"', false);
        $response->assertDontSee('different-week-product');
    }

    /** @test */
    public function product_pages_use_the_short_tagline_in_the_title_without_review_wording()
    {
        $product = Product::factory()->create([
            'name' => 'SaaSOffers',
            'slug' => 'saasoffers',
            'tagline' => 'Startup Credits Platform',
            'product_page_tagline' => '',
            'published_at' => now(),
            'votes_count' => 1,
        ]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $response->assertSee(
            '<title>SaaSOffers : Startup Credits Platform</title>',
            false
        );
        $response->assertDontSee('Review', false);
    }

    /** @test */
    public function product_pages_prefer_the_visible_product_page_tagline_in_the_title_when_present()
    {
        $product = Product::factory()->create([
            'name' => 'Cloudbrief',
            'slug' => 'cloudbrief',
            'tagline' => 'AI notes for teams',
            'product_page_tagline' => 'Shared AI meeting notes for remote teams',
            'published_at' => now(),
            'votes_count' => 1,
        ]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $response->assertSee(
            '<title>Cloudbrief : Shared AI meeting notes for remote teams</title>',
            false
        );
    }

    /** @test */
    public function product_pages_do_not_cut_titles_off_mid_phrase_when_the_tagline_is_longer()
    {
        $product = Product::factory()->create([
            'name' => 'Bulkmark',
            'slug' => 'bulkmark',
            'tagline' => 'Auto-tag and organize X bookmarks with AI for researchers managing extensive reading lists.',
            'seo_title' => 'Bulkmark: Productivity',
            'product_page_tagline' => '',
            'published_at' => now(),
            'votes_count' => 1,
        ]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $response->assertSee(
            '<title>Bulkmark : Auto-tag and organize X bookmarks with AI for researchers managing extensive reading lists.</title>',
            false
        );
        $response->assertSee(
            '<meta property="og:title" content="Bulkmark : Auto-tag and organize X bookmarks with AI for researchers managing extensive reading lists.">',
            false
        );
    }

    /** @test */
    public function product_pages_use_a_visible_semantic_h1_and_do_not_fabricate_ratings_or_free_offers()
    {
        $product = Product::factory()->create([
            'name' => 'Trustworthy Product',
            'slug' => 'trustworthy-product',
            'price' => 0,
            'votes_count' => 0,
        ]);

        $disk = Storage::fake('public');
        $source = public_path('images/branding/site-logo.png');
        $disk->put('product_media/cover.png', file_get_contents($source));
        $product->media()->create(['path' => 'product_media/cover.png', 'type' => 'image', 'alt_text' => 'Product screenshot']);
        [$width, $height] = getimagesize($source);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $this->assertStringStartsWith('<!DOCTYPE html>', ltrim($response->getContent()));
        $response->assertSee('width="'.$width.'" height="'.$height.'"', false);
        $response->assertSee('<h1 class="site-heading-text', false);
        $response->assertSee('Trustworthy Product');
        $response->assertDontSee('AggregateRating', false);
        $response->assertDontSee('ratingCount', false);
        $response->assertDontSee('"offers"', false);
    }

    /** @test */
    public function product_pages_emit_an_offer_only_when_a_positive_price_is_available()
    {
        $product = Product::factory()->create([
            'name' => 'Paid Product',
            'slug' => 'paid-product',
            'price' => 19.99,
            'currency' => 'usd',
        ]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $response->assertSee('"@type": "Offer"', false);
        $response->assertSee('"price": "19.99"', false);
        $response->assertSee('"priceCurrency": "USD"', false);
    }

    /** @test */
    public function product_page_faq_uses_an_accordion_and_matches_the_faq_schema()
    {
        $answer = implode(' ', array_fill(0, 110, 'verified'));
        $product = Product::factory()->create([
            'name' => 'FAQ Product',
            'slug' => 'faq-product',
            'description' => '<h2>Frequently Asked Questions</h2><dl>'
                .'<dt>Who is FAQ Product for?</dt><dd>'.$answer.'</dd>'
                .'</dl>',
        ]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $response->assertSee('FAQ about FAQ Product');
        $response->assertSee('<details class="group', false);
        $response->assertSee('Who is FAQ Product for?');
        $response->assertSee('"@type": "FAQPage"', false);
        $response->assertSee('"name": "Who is FAQ Product for?"', false);
        $response->assertSee('…', false);
    }

    /** @test */
    public function generated_description_faq_is_moved_to_the_accordion_and_schema()
    {
        $product = Product::factory()->create([
            'name' => 'Generated Product',
            'slug' => 'generated-product',
            'description' => '<p><strong>Generated Product manages team workflows.</strong></p>'
                .'<p>It keeps project work organized.</p>'
                .'<h2><strong>What are the key features of Generated Product?</strong></h2>'
                .'<ul><li>Shared tasks</li><li>Approvals</li><li>Reporting</li></ul>'
                .'<h2><strong>Frequently asked questions about Generated Product</strong></h2>'
                .'<dl><dt><strong>Who can use Generated Product?</strong></dt><dd>Small teams can use it to organize project work.</dd></dl>',
        ]);

        $response = $this->get(route('products.show', $product->slug));

        $response->assertOk();
        $response->assertSee('FAQ about Generated Product');
        $response->assertDontSee('Read full editorial notes');
        $this->assertSame(1, substr_count($response->getContent(), '<li>Shared tasks</li>'));
        $response->assertDontSee('<span>Shared tasks</span>', false);
        $response->assertSee('Who can use Generated Product?');
        $response->assertSee('"@type": "FAQPage"', false);
        $response->assertDontSee('<h3><strong>Frequently asked questions about Generated Product</strong></h3>', false);
    }
}
