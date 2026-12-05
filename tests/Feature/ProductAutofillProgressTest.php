<?php

namespace Tests\Feature;

use App\Http\Controllers\ProductController;
use App\Services\CategoryClassifier;
use App\Services\ListingGenerationService;
use App\Services\LogoExtractorService;
use App\Services\ProductLogoResolver;
use App\Services\ScreenshotService;
use App\Services\TechStackDetectorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductAutofillProgressTest extends TestCase
{
    public function test_initial_metadata_returns_name_for_a_reachable_site(): void
    {
        Http::fake(['*' => Http::response('<html><head><title>SaveGenie | Savings app</title><meta name="description" content="Track savings goals."></head><body><h1>SaveGenie</h1></body></html>', 200)]);
        $this->mock(ProductLogoResolver::class, fn ($mock) => $mock->shouldReceive('discoverReplacementLogoUrl')->andReturn(null));
        $this->mock(ScreenshotService::class, fn ($mock) => $mock->shouldReceive('capture')->andReturn(null));

        $response = app(ProductController::class)->fetchInitialMetadata(Request::create('/', 'POST', ['url' => 'https://8.8.8.8']));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('SaveGenie', $response->getData(true)['name']);
    }

    public function test_blocked_homepage_autofill_reuses_firecrawl_for_name_and_logo_in_both_responses(): void
    {
        config(['services.firecrawl.enabled' => true, 'services.firecrawl.api_key' => 'test-key']);
        $url = 'https://8.8.8.8';
        $icon = $url.'/brand.svg';
        $recovered = '<html><head><title>StorePix | Store images</title><link rel="icon" href="/brand.svg"></head><body>StorePix</body></html>';
        Http::fake([
            'api.firecrawl.dev/*' => Http::response(['success' => true, 'data' => [
                'markdown' => str_repeat('Design extension store screenshots. ', 15),
                'rawHtml' => $recovered,
                'metadata' => ['statusCode' => 200, 'ogSiteName' => 'StorePix'],
            ]]),
            $icon => Http::response('<svg xmlns="http://www.w3.org/2000/svg"></svg>', 200, ['Content-Type' => 'image/svg+xml']),
            $url.'/' => Http::response('Access denied', 403),
            $url => Http::response('Access denied', 403),
            '*' => Http::response('', 404),
        ]);
        $this->mock(ListingGenerationService::class, fn ($mock) => $mock->shouldReceive('generate')->twice()
            ->with('StorePix', \Mockery::on(fn ($source) => str_contains($source, 'Design extension store screenshots.')))
            ->andReturn(['description' => '<p>Design screenshots for extension stores.</p>']));
        $this->mock(TechStackDetectorService::class, fn ($mock) => $mock->shouldReceive('detect')->andReturn([]));

        $request = fn () => Request::create('/', 'POST', ['url' => $url]);
        $jsonResponse = app(ProductController::class)->processUrl($request());
        $this->assertSame(200, $jsonResponse->getStatusCode());
        $json = $jsonResponse->getData(true);

        $stream = app(ProductController::class)->processUrlStream($request());
        $output = '';
        ob_start(function ($chunk) use (&$output) {
            $output .= $chunk;

            return '';
        }, 1);
        try {
            $stream->sendContent();
        } finally {
            ob_end_clean();
        }
        $events = array_map(fn ($line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR), explode("\n", trim($output)));
        $streamed = end($events)['data'];
        foreach ([$json, $streamed] as $data) {
            $this->assertSame('StorePix', $data['name']);
            $this->assertStringStartsWith('data:image/svg+xml;base64,', $data['logos'][0]);
        }

        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), 'api.firecrawl.dev')));
    }

    public function test_empty_logo_candidates_return_an_empty_list(): void
    {
        Http::fake(['*' => Http::response('', 404)]);

        $this->assertSame([], app(LogoExtractorService::class)->extract('https://8.8.8.8', '<html></html>'));
    }

    public function test_progress_announces_media_work_before_the_service_runs(): void
    {
        Http::fake(['*' => Http::response('<html><body>Example</body></html>')]);
        $output = '';
        $this->mock(LogoExtractorService::class, function ($mock) use (&$output) {
            $mock->shouldReceive('extract')->once()->andReturnUsing(function () use (&$output) {
                $this->assertStringContainsString('Finding additional logo options, pricing page, and socials...', $output);

                return ['https://example.com/logo.png'];
            });
        });
        $this->mock(CategoryClassifier::class, function ($mock) {
            $mock->shouldNotReceive('classify');
        });
        $this->mock(TechStackDetectorService::class, function ($mock) {
            $mock->shouldReceive('detect')->once()->andReturn([]);
        });
        $this->mock(ScreenshotService::class, function ($mock) {
            $mock->shouldNotReceive('capture');
        });

        $response = app(ProductController::class)->processUrlStream(Request::create('/', 'POST', [
            'url' => 'https://8.8.8.8',
            'name' => 'Example',
            'fetch_content' => false,
        ]));

        ob_start(function ($chunk) use (&$output) {
            $output .= $chunk;

            return '';
        }, 1);
        try {
            $response->sendContent();
        } finally {
            ob_end_clean();
        }

        $events = array_map(fn ($line) => json_decode($line, true, 512, JSON_THROW_ON_ERROR), array_filter(explode("\n", trim($output))));
        $messages = array_column($events, 'message');
        $this->assertContains('Done!', $messages, $output);
        $this->assertLessThan(array_search('Classifying features and categories...', $messages), array_search('Finding additional logo options, pricing page, and socials...', $messages));
        $this->assertLessThan(array_search('Applying extracted data to the form...', $messages), array_search('Classifying features and categories...', $messages));
        $this->assertSame('Classifying features and categories', $events[array_search('Finding additional logo options, pricing page, and socials...', $messages)]['next_message']);
        $this->assertSame('Done!', end($events)['message']);
        $this->assertArrayNotHasKey('screenshot_url', end($events)['data']);
        $this->assertSame([], end($events)['data']['field_errors']);
        $this->assertNotContains('Refreshing website screenshot...', $messages);
    }
    public function test_failed_stream_reports_an_error_without_erasing_partial_fields(): void
    {
        foreach ([Http::response('Denied', 403), Http::response('<title>Just a moment...</title>', 200)] as $failure) {
            Http::fake(['*' => $failure]);
            $response = app(ProductController::class)->processUrlStream(Request::create('/', 'POST', ['url' => 'https://8.8.8.8', 'name' => 'Existing name']));
            $output = '';
            ob_start(function ($chunk) use (&$output) { $output .= $chunk; return ''; }, 1);
            try {
                $response->sendContent();
            } finally {
                ob_end_clean();
            }
            $events = array_map(fn ($line) => json_decode($line, true), array_filter(explode("\n", trim($output))));
            $data = end($events)['data'];
            $this->assertNotEmpty($data['error']);
            $this->assertArrayNotHasKey('categories', $data);
            $this->assertArrayNotHasKey('tagline', $data);
            $this->assertNotContains('Done!', array_column($events, 'message'));
        }
    }

    public function test_initial_metadata_rejects_challenge_pages_before_extracting_identity(): void
    {
        Http::fake(['*' => Http::response('<title>Just a moment...</title>')]);
        $response = app(ProductController::class)->fetchInitialMetadata(Request::create('/', 'POST', ['url' => 'https://8.8.8.8']));
        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('verification', $response->getData(true)['error']);
    }

}
