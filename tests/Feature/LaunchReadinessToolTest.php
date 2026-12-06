<?php

namespace Tests\Feature;

use App\Models\ToolScan;
use App\Models\ToolUser;
use App\Support\LaunchReadinessBranding;
use App\Support\LaunchReadinessGuestSession;
use App\Support\ToolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LaunchReadinessToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_footer_badges_and_image_links_are_in_page_html(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $admin = ToolUser::query()->create(['name' => 'Admin', 'email' => 'qhameemb@gmail.com']);
        $endpoint = route('launch-readiness.settings.badges.update', ['toolSlug' => $slug]);
        $badges = [['name' => 'Example badge', 'code' => '<a href="https://example.com"><img src="https://example.com/badge.png" width="600" height="300"></a>']];

        $this->actingAs($admin, 'tool_user')->patch($endpoint, ['badges' => $badges])->assertRedirect();
        $this->assertSame($badges, app(\App\Support\LaunchReadinessBadges::class)->all());
        $this->get(route('launch-readiness.settings', ['toolSlug' => $slug, 'tab' => 'badges']))
            ->assertOk()->assertSee('Save badges');
        $this->get(route('launch-readiness.index', ['toolSlug' => $slug]))->assertOk()
            ->assertSee('aria-label="Site badges"', false)
            ->assertSee('href="https://example.com"', false)
            ->assertSee('src="https://example.com/badge.png"', false)
            ->assertDontSee('<iframe', false);

        $badges[0]['code'] = '<svg width="100" height="50"></svg>';
        $this->patch($endpoint, ['badges' => $badges])->assertRedirect();
        $this->assertSame($badges, app(\App\Support\LaunchReadinessBadges::class)->all());
        $this->get(route('launch-readiness.index', ['toolSlug' => $slug]))->assertOk()
            ->assertSee('sandbox="allow-scripts allow-popups allow-popups-to-escape-sandbox"', false);
        $this->patch($endpoint, [])->assertRedirect();
        $this->assertSame([], app(\App\Support\LaunchReadinessBadges::class)->all());
        $this->get(route('launch-readiness.index', ['toolSlug' => $slug]))
            ->assertDontSee('aria-label="Site badges"', false);
    }

    public function test_footer_badges_require_admin_and_valid_embed_codes(): void
    {
        Storage::fake('local');
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $endpoint = route('launch-readiness.settings.badges.update', ['toolSlug' => $slug]);
        $user = ToolUser::query()->create(['name' => 'Member', 'email' => 'member@example.com']);
        $this->actingAs($user, 'tool_user')->patch($endpoint, [])->assertForbidden();
        $this->get(route('launch-readiness.settings', ['toolSlug' => $slug, 'tab' => 'badges']))
            ->assertOk()->assertDontSee('Save badges');

        $user->forceFill(['email' => 'qhameemb@gmail.com'])->save();
        $this->patch($endpoint, ['badges' => [['name' => 'Missing code', 'code' => '']]])
            ->assertSessionHasErrors('badges.0.code');
        $this->assertSame([], app(\App\Support\LaunchReadinessBadges::class)->all());
    }

    public function test_launch_readiness_homepage_renders_check_overview(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $homepageH1 = app(LaunchReadinessBranding::class)->homepageH1();

        $response = $this->get(route('launch-readiness.index', ['toolSlug' => $slug]));

        $response->assertOk();
        $response->assertSee($homepageH1);
        $response->assertSee('What this tool checks');        $response->assertDontSee('This check will run when analysis starts.');
        $response->assertSee('Meta Information');
    }

    public function test_launch_readiness_homepage_shows_three_latest_completed_public_sites(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        foreach ([
            ['fourth', 'fourth.example', 'Good score', true],
            ['older', 'first.example', 'Good score', true],
            ['third', 'third.example', 'Good score', true],
            ['second', 'second.example', 'Good score', true],
            ['first', 'www.first.example', 'Good score', true],
            ['unlisted', 'unlisted.example', 'Good score', false],
            ['pending', 'first.example', 'Waiting to render', true],
        ] as $index => [$token, $host, $status, $public]) {
            ToolScan::query()->create([
                'tool_key' => ToolSettings::LAUNCH_READINESS_KEY,
                'result_token' => $token.'-homepage-scan-token',
                'submitted_url' => 'https://'.$host,
                'normalized_url' => 'https://'.$host,
                'final_url' => 'https://'.$host,
                'final_host' => $host,
                'status_label' => $status,
                'save_to_history' => $public,
                'launch_score' => 86,
                'audit_payload' => ['summary' => ['page_title' => ucfirst($token).' site']],
                'scanned_at' => now()->subMinutes(10 - $index),
            ]);
        }

        $response = $this->get(route('launch-readiness.index', ['toolSlug' => $slug]))->assertOk();
        $response->assertSeeInOrder(['Recent public scans', 'First site', 'Second site', 'Third site']);
        $response->assertSee(route('launch-readiness.results.show', [
            'toolSlug' => $slug,
            'toolScan' => 'first-homepage-scan-token',
        ]));
        foreach (['fourth', 'older', 'unlisted', 'pending'] as $token) {
            $response->assertDontSee($token.'-homepage-scan-token');
        }
    }

    public function test_launch_readiness_homepage_links_checks_to_guide_pages(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        $response = $this->get(route('launch-readiness.index', ['toolSlug' => $slug]));

        $response->assertOk();
        $response->assertSee(route('launch-readiness.guides.show', ['toolSlug' => $slug, 'guideSlug' => 'title-tag']), false);
        $response->assertSee(route('launch-readiness.guides.show', ['toolSlug' => $slug, 'guideSlug' => 'meta-description']), false);
    }

    public function test_launch_readiness_guide_page_renders_with_seo_metadata(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        $response = $this->get(route('launch-readiness.guides.show', ['toolSlug' => $slug, 'guideSlug' => 'title-tag']));

        $response->assertOk();
        $response->assertSee('Title Tag: Write Search Titles That Explain the Page Fast');
        $response->assertSee('<title>Title Tag Guide for Better Search Clicks</title>', false);
        $response->assertSee('Learn what a title tag does, why it matters, and how to write cleaner titles before launching a page.', false);
    }

    public function test_launch_readiness_unknown_guide_page_returns_not_found(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        $this->get(route('launch-readiness.guides.show', ['toolSlug' => $slug, 'guideSlug' => 'not-a-real-check']))
            ->assertNotFound();
    }

    public function test_launch_readiness_scan_is_saved_and_redirects_to_results(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        Http::fake([
            'https://example.com' => Http::response('<html lang="en"><head><title>Example Launch Page</title><meta name="description" content="A thoughtful description for launch readiness testing."><link rel="canonical" href="https://example.com"><link rel="icon" href="/favicon.ico"><meta name="viewport" content="width=device-width, initial-scale=1"><meta property="og:title" content="Example"><meta property="og:description" content="OG description"><meta property="og:type" content="website"><meta property="og:image" content="https://example.com/og.png"><meta name="twitter:card" content="summary_large_image"><script type="application/ld+json">{}</script></head><body><header></header><main><h1>Example</h1><h2>Why we built this</h2><p>We built this product after working closely with customers and documenting our results in public.</p><a href="/pricing">Get started</a><a href="/privacy">Privacy</a><img src="/hero.png" alt="Hero"></main><footer></footer></body></html>', 200, [
                'Content-Encoding' => 'br',
                'Strict-Transport-Security' => 'max-age=31536000',
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'SAMEORIGIN',
            ]),
            'https://example.com/og.png' => Http::response('', 200, ['Content-Type' => 'image/png']),
            'https://example.com/pricing' => Http::response('', 404),
            'https://example.com/privacy' => Http::response('', 403),
            'https://example.com/favicon.ico' => Http::response('ico', 200, [
                'Content-Type' => 'image/x-icon',
            ]),
            'https://example.com/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://example.com/sitemap.xml' => Http::response('<?xml version="1.0" encoding="UTF-8"?><urlset></urlset>', 200),
        ]);

        $response = $this->post(route('launch-readiness.analyze', ['toolSlug' => $slug]), [
            'url' => 'example.com',
            'save_to_history' => '1',
        ]);

        $scan = ToolScan::query()->first();

        $response->assertRedirect(route('launch-readiness.results.show', ['toolSlug' => $slug, 'toolScan' => $scan]));
        $this->assertNotNull($scan);
        $this->assertTrue($scan->save_to_history);
        $this->assertSame('example.com', $scan->submitted_url);
        $this->assertSame('https://example.com', $scan->normalized_url);
        $this->assertGreaterThan(0, $scan->launch_score);
        $faviconCheck = collect($scan->audit_payload['categories'] ?? [])
            ->flatMap(fn (array $category) => $category['checks'] ?? [])
            ->firstWhere('key', 'favicon');
        $openGraphImageCheck = collect($scan->audit_payload['categories'] ?? [])
            ->flatMap(fn (array $category) => $category['checks'] ?? [])
            ->firstWhere('key', 'open_graph_image');
        $this->assertSame('Favicon found and reachable: favicon.ico (HTTP 200).', $faviconCheck['summary'] ?? null);
        $this->assertSame('https://example.com/favicon.ico', $faviconCheck['meta']['preview_url'] ?? null);
        $this->assertSame('https://example.com/og.png', $openGraphImageCheck['meta']['preview_url'] ?? null);

        $resultResponse = $this->get(route('launch-readiness.results.show', ['toolSlug' => $slug, 'toolScan' => $scan]));
        $resultResponse->assertOk();
        $resultResponse->assertSeeInOrder(['Warnings (', 'Passed checks (', 'Example social preview']);
        $resultResponse->assertSee('Filter by category');
        $resultResponse->assertSee('Fix prompt');
        $resultResponse->assertSee('Copy prompt');
        $resultResponse->assertSee('Download Markdown');
        $this->get(route('launch-readiness.results.markdown', ['toolSlug' => $slug, 'toolScan' => $scan]))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="launch-readiness-examplecom.md"')
            ->assertSee('## Fix priorities', false)
            ->assertSee('### Rendered text contrast — Not measured', false)
            ->assertSee('HTTP 404 · https://example.com/pricing', false);
        $resultResponse->assertSee('Fix issues with an LLM');
        $resultResponse->assertSee('Act as a senior web engineer specializing in technical SEO', false);
    }

    public function test_audit_distinguishes_fallbacks_and_unverified_resources(): void
    {
        Http::fake([
            'https://example.com' => Http::response('<meta name="robots" content="noindex"><meta property="og:image" content="/preview"><img src="/missing.png"><img src="/decorative.png" alt=""><a href="/gone">Gone</a><a href="/blocked">Blocked</a>'),
            'https://example.com/gone' => Http::response('', 410),
            'https://example.com/blocked' => Http::response('', 403),
            'https://example.com/*' => Http::response('<html>Fallback</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $report = app(\App\Services\LaunchReadinessAuditService::class)->run('https://example.com');
        $checks = collect($report['categories'])->pluck('checks')->collapse()->keyBy('key');

        foreach (['robots_txt', 'sitemap_xml', 'open_graph_image'] as $key) {
            $this->assertSame('warning', $checks[$key]['status']);
        }
        $this->assertTrue($checks['indexability']['meta']['launch_blocker']);
        $this->assertSame(['Missing alt attribute · /missing.png', 'Empty alt text · /decorative.png'], $checks['image_alt_text']['meta']['evidence']);
        $this->assertSame(['HTTP 410 · https://example.com/gone', 'Unable to verify (HTTP 403) · https://example.com/blocked'], $checks['internal_links']['meta']['evidence']);
    }

    public function test_audit_checks_headers_search_directives_and_markup_evidence(): void
    {
        $html = <<<'HTML'
        <html><head>
            <meta name="robots" content="index, follow">
            <meta name="Googlebot" content="none">
            <script type="application/ld+json">{broken json}</script>
        </head><body>
            <h1>Example</h1><h4>Skipped heading</h4>
            <form>
                <label>Search <input name="q"></label>
                <span id="email-label">Email</span>
                <input type="email" aria-labelledby="email-label">
                <input type="submit" value="Go">
                <input type="HIDDEN" name="token">
            </form>
            <img src="/decorative.svg" alt="">
        </body></html>
        HTML;

        Http::fake([
            'https://example.com' => Http::response($html, 200, [
                'content-encoding' => 'gzip',
                'strict-transport-security' => 'max-age=3600',
                'x-content-type-options' => 'nosniff',
                'x-frame-options' => 'DENY',
            ]),
            'https://example.com/*' => Http::response('', 404),
        ]);

        $report = app(\App\Services\LaunchReadinessAuditService::class)->run('https://example.com');
        $checks = collect($report['categories'])->pluck('checks')->collapse()->keyBy('key');

        foreach (['compression', 'form_labels', 'image_alt_text'] as $key) {
            $this->assertSame('pass', $checks[$key]['status'], $key);
        }
        foreach (['heading_hierarchy', 'structured_data', 'security_headers'] as $key) {
            $this->assertSame('warning', $checks[$key]['status'], $key);
        }
        $this->assertSame('fail', $checks['indexability']['status']);
        $this->assertSame('Launch blocker detected', $report['status_label']);
        $this->assertLessThan(55, $report['launch_score']);
        Http::assertSent(fn ($request) => $request->url() === 'https://example.com'
            && $request->hasHeader('Accept-Encoding', 'gzip, deflate'));
    }

    public function test_extended_audit_distinguishes_fast_and_measured_checks(): void
    {
        config(['services.launch_readiness.renderer_url' => 'https://renderer.example/audit']);
        $html = <<<'HTML'
        <html lang="en"><head><title>Analytics reporting</title>
        <script type="application/ld+json">{"@type":"Product","name":"Invisible Widget"}</script>
        </head><body><main><h1>Independent coffee roasters</h1>
        <img src="http://example.com/photo.png" alt="" role="presentation">
        <form action="http://example.com/send"><input aria-label="Email"></form>
        </main></body></html>
        HTML;

        Http::fake([
            'https://renderer.example/audit' => Http::response([
                'html' => $html,
                'measurements' => [
                    'viewports' => [
                        ['name' => 'Desktop', 'contrast' => ['count' => 1, 'evidence' => ['h1 · 2.5:1']], 'axe' => ['count' => 0],
                            'layout' => ['width' => 1366, 'overflow' => 0, 'blocked' => []]],
                        ['name' => 'Mobile', 'contrast' => ['count' => 0], 'axe' => ['count' => 0],
                            'layout' => ['width' => 390, 'overflow' => 40, 'blocked' => []]],
                    ],
                    'performance' => ['domContentLoadedMs' => 850, 'requests' => 12, 'lcpMs' => 1100, 'thirdPartyOriginCount' => 2],
                    'errors' => ['TypeError'],
                ],
            ]),
            'https://example.com' => Http::response($html),
            'https://example.com/robots.txt' => Http::response("User-agent: *\nDisallow: /\nUser-agent: Googlebot\nAllow: /"),
            'https://example.com/sitemap.xml' => Http::response('<urlset><url><loc>relative-path</loc></url></urlset>'),
            'https://example.com/llms.txt' => Http::response('# Example'),
            'https://example.com/*' => Http::response('', 404),
        ]);

        $report = app(\App\Services\LaunchReadinessAuditService::class)->run('https://example.com');
        $checks = collect($report['categories'])->pluck('checks')->collapse()->keyBy('key');

        $this->assertCount(40, $checks);
        foreach (['topic_alignment', 'robots_txt', 'sitemap_xml', 'structured_data', 'responsive_layout', 'browser_errors'] as $key) {
            $this->assertSame('warning', $checks[$key]['status'], $key);
        }
        $this->assertSame(['* · Disallow: /', 'bingbot · Disallow: /'], $checks['robots_txt']['meta']['evidence']);
        $this->assertSame('fail', $checks['insecure_destinations']['status']);
        $this->assertSame('fail', $checks['text_contrast']['status']);
        $this->assertSame('Measured 2 of 2 viewports. 1 confirmed contrast failure. 0 samples need manual review.', $checks['text_contrast']['summary']);
        $manual = \App\Services\LaunchReadinessBrowserChecks::results([
            'viewports' => [['name' => 'Mobile', 'contrast' => ['count' => 0, 'needsReview' => 1]]],
        ])['text_contrast'];
        $this->assertSame('warning', $manual['status']);
        $this->assertStringContainsString('0 confirmed contrast failures', $manual['summary']);
        $this->assertStringContainsString('before changing any colors', $manual['fix']);
        $this->assertSame('info', $checks['llms_txt']['status']);
        $this->assertSame('info', $checks['browser_performance']['status']);
        $this->assertSame('pass', $checks['axe_accessibility']['status']);
        $this->assertSame([], $checks['image_alt_text']['meta']['evidence']);
        $this->assertCount(1, Http::recorded(fn ($request) => $request->url() === 'https://renderer.example/audit'));
    }

    public function test_audit_excludes_inline_script_text_and_other_bot_indexing_rules(): void
    {
        $html = '<html><body><h1>Example</h1><script>'.str_repeat('/* Invisible script text */', 40).'</script></body></html>';

        Http::fake([
            'https://example.com' => Http::response($html, 200, [
                'x-robots-tag' => ['otherbot: noindex, nofollow', 'max-snippet: 50'],
                'x-encoded-content-encoding' => 'gzip',
            ]),
            'https://example.com/*' => Http::response('', 404),
        ]);

        $report = app(\App\Services\LaunchReadinessAuditService::class)->run('https://example.com');
        $checks = collect($report['categories'])->pluck('checks')->collapse()->keyBy('key');

        $this->assertSame('pass', $checks['indexability']['status']);
        $this->assertSame('fail', $checks['crawlable_content']['status']);
        $this->assertSame('pass', $checks['compression']['status']);
    }

    public function test_incomplete_scan_does_not_publish_a_scored_report(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        Http::fake(['https://example.com/consent' => Http::response('<html>Consent required</html>')]);

        $response = $this->postJson(route('launch-readiness.analyze', ['toolSlug' => $slug]), [
            'url' => 'https://example.com/consent',
            'save_to_history' => true,
        ]);

        $response->assertOk()->assertJsonPath('scan_complete', false);
        $scan = ToolScan::query()->sole();
        $this->assertFalse($scan->save_to_history);
        $this->get(route('launch-readiness.results.show', ['toolSlug' => $slug, 'toolScan' => $scan]))
            ->assertOk()->assertSee('Scan incomplete')->assertDontSee('Fix prompt');
    }

    public function test_launch_readiness_meta_description_check_warns_when_description_is_too_short(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        Http::fake([
            'https://example.com' => Http::response('<html lang="en"><head><title>Example Launch Page</title><meta name="description" content="Short meta description for testing warnings."><link rel="canonical" href="https://example.com"><link rel="icon" href="/favicon.ico"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><main><h1>Example</h1><p>Test page.</p></main></body></html>', 200),
            'https://example.com/favicon.ico' => Http::response('ico', 200, ['Content-Type' => 'image/x-icon']),
            'https://example.com/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://example.com/sitemap.xml' => Http::response('<?xml version="1.0" encoding="UTF-8"?><urlset></urlset>', 200),
        ]);

        $this->post(route('launch-readiness.analyze', ['toolSlug' => $slug]), [
            'url' => 'example.com',
            'save_to_history' => '1',
        ]);

        $scan = ToolScan::query()->firstOrFail();

        $metaDescriptionCheck = collect($scan->audit_payload['categories'] ?? [])
            ->flatMap(fn (array $category) => $category['checks'] ?? [])
            ->firstWhere('key', 'meta_description');

        $this->assertSame('warning', $metaDescriptionCheck['status'] ?? null);
        $this->assertStringContainsString('outside the recommended 120-160 character range', $metaDescriptionCheck['summary'] ?? '');
    }

    public function test_launch_readiness_title_tag_check_warns_when_title_length_is_outside_recommended_range(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        Http::fake([
            'https://example.com' => Http::response('<html lang="en"><head><title>Short title</title><meta name="description" content="This meta description is intentionally long enough to stay inside the recommended range for the launch readiness audit length check."><link rel="canonical" href="https://example.com"><link rel="icon" href="/favicon.ico"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><main><h1>Example</h1><p>Test page.</p></main></body></html>', 200),
            'https://example.com/favicon.ico' => Http::response('ico', 200, ['Content-Type' => 'image/x-icon']),
            'https://example.com/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://example.com/sitemap.xml' => Http::response('<?xml version="1.0" encoding="UTF-8"?><urlset></urlset>', 200),
        ]);

        $this->post(route('launch-readiness.analyze', ['toolSlug' => $slug]), [
            'url' => 'example.com',
            'save_to_history' => '1',
        ]);

        $scan = ToolScan::query()->firstOrFail();

        $titleCheck = collect($scan->audit_payload['categories'] ?? [])
            ->flatMap(fn (array $category) => $category['checks'] ?? [])
            ->firstWhere('key', 'title_tag');

        $this->assertSame('warning', $titleCheck['status'] ?? null);
        $this->assertStringContainsString('outside the recommended 30-60 character range', $titleCheck['summary'] ?? '');
    }

    public function test_launch_readiness_meta_description_check_warns_when_description_is_too_long(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $longMetaDescription = str_repeat('This launch readiness test description intentionally runs long so the audit can verify recommended snippet-length warnings. ', 2);

        Http::fake([
            'https://example.com' => Http::response('<html lang="en"><head><title>Example Launch Page</title><meta name="description" content="' . e($longMetaDescription) . '"><link rel="canonical" href="https://example.com"><link rel="icon" href="/favicon.ico"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><main><h1>Example</h1><p>Test page.</p></main></body></html>', 200),
            'https://example.com/favicon.ico' => Http::response('ico', 200, ['Content-Type' => 'image/x-icon']),
            'https://example.com/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://example.com/sitemap.xml' => Http::response('<?xml version="1.0" encoding="UTF-8"?><urlset></urlset>', 200),
        ]);

        $this->post(route('launch-readiness.analyze', ['toolSlug' => $slug]), [
            'url' => 'example.com',
            'save_to_history' => '1',
        ]);

        $scan = ToolScan::query()->firstOrFail();

        $metaDescriptionCheck = collect($scan->audit_payload['categories'] ?? [])
            ->flatMap(fn (array $category) => $category['checks'] ?? [])
            ->firstWhere('key', 'meta_description');

        $this->assertSame('warning', $metaDescriptionCheck['status'] ?? null);
        $this->assertStringContainsString('outside the recommended 120-160 character range', $metaDescriptionCheck['summary'] ?? '');
    }

    public function test_launch_readiness_open_graph_check_warns_when_og_title_or_description_length_is_outside_recommended_range(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $longOgDescription = str_repeat('This Open Graph description is intentionally verbose so the audit can verify recommended snippet-length warnings for social preview metadata. ', 2);

        Http::fake([
            'https://example.com' => Http::response('<html lang="en"><head><title>Example Launch Page With A Reasonable Length</title><meta name="description" content="This meta description is intentionally long enough to stay inside the recommended range for the launch readiness audit length check."><meta property="og:title" content="Tiny OG"><meta property="og:description" content="' . e($longOgDescription) . '"><meta property="og:type" content="website"><link rel="canonical" href="https://example.com"><link rel="icon" href="/favicon.ico"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><main><h1>Example</h1><p>Test page.</p></main></body></html>', 200),
            'https://example.com/favicon.ico' => Http::response('ico', 200, ['Content-Type' => 'image/x-icon']),
            'https://example.com/robots.txt' => Http::response("User-agent: *\nAllow: /", 200),
            'https://example.com/sitemap.xml' => Http::response('<?xml version="1.0" encoding="UTF-8"?><urlset></urlset>', 200),
        ]);

        $this->post(route('launch-readiness.analyze', ['toolSlug' => $slug]), [
            'url' => 'example.com',
            'save_to_history' => '1',
        ]);

        $scan = ToolScan::query()->firstOrFail();

        $openGraphCheck = collect($scan->audit_payload['categories'] ?? [])
            ->flatMap(fn (array $category) => $category['checks'] ?? [])
            ->firstWhere('key', 'open_graph_basics');

        $this->assertSame('warning', $openGraphCheck['status'] ?? null);
        $this->assertStringContainsString('recommended lengths could be improved', $openGraphCheck['summary'] ?? '');
        $this->assertStringContainsString('og:title', $openGraphCheck['summary'] ?? '');
        $this->assertStringContainsString('og:description', $openGraphCheck['summary'] ?? '');
    }

    public function test_launch_readiness_policy_pages_are_linked_from_the_footer(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $parameters = ['toolSlug' => $slug];
        $checker = $this->get(route('launch-readiness.index', $parameters));

        foreach (['terms' => 'Terms and Conditions', 'privacy' => 'Privacy Policy'] as $policy => $label) {
            $url = route('launch-readiness.policies.'.$policy, $parameters);
            $checker->assertSee('href="'.$url.'"', false);

            $this->get($url)
                ->assertOk()
                ->assertSee('aria-label="Breadcrumb"', false)
                ->assertSee('aria-current="page" class="font-medium text-neutral-800">'.$label, false)
                ->assertSee('href="'.route('launch-readiness.index', $parameters).'"', false);
        }
    }

    public function test_launch_readiness_history_redirects_to_public_scans_with_query_parameters(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $query = '?q=example.com&sort=score&per_page=20&page=2';

        $this->get("/tools/{$slug}/history{$query}")
            ->assertStatus(301)
            ->assertRedirect("/tools/{$slug}/public-scans{$query}");
    }

    public function test_launch_readiness_history_page_renders_custom_layout(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        ToolScan::query()->create([
            'tool_key' => ToolSettings::LAUNCH_READINESS_KEY,
            'result_token' => 'history-scan-token',
            'submitted_url' => 'https://example.com',
            'normalized_url' => 'https://example.com',
            'final_url' => 'https://example.com',
            'final_host' => 'example.com',
            'launch_score' => 84,
            'seo_score' => 89,
            'ai_score' => 85,
            'trust_score' => 80,
            'passed_checks' => 31,
            'warning_checks' => 7,
            'failed_checks' => 1,
            'status_label' => 'Good score',
            'save_to_history' => true,
            'audit_payload' => [],
            'scanned_at' => now(),
        ]);

        $response = $this->get(route('launch-readiness.history', ['toolSlug' => $slug]));

        $response->assertOk();
        $response->assertSee('Public Scans');
        $response->assertSee('aria-current="page"', false);
        $response->assertSee('Search domains...');
        $response->assertSee('12 / page');
        $response->assertViewHas('history', fn ($history) => $history->perPage() === 12);
        $response->assertSee('Go to');
        $response->assertSee('Passed');

        $this->get(route('launch-readiness.history', ['toolSlug' => $slug, 'per_page' => 10]))
            ->assertOk()
            ->assertViewHas('history', fn ($history) => $history->perPage() === 12);
    }

    public function test_launch_readiness_history_page_only_shows_latest_saved_scan_per_url(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        ToolScan::query()->create([
            'tool_key' => ToolSettings::LAUNCH_READINESS_KEY,
            'result_token' => 'older-history-scan-token',
            'submitted_url' => 'https://example.com',
            'normalized_url' => 'https://example.com',
            'final_url' => 'https://example.com',
            'final_host' => 'example.com',
            'launch_score' => 61,
            'seo_score' => 70,
            'ai_score' => 64,
            'trust_score' => 60,
            'passed_checks' => 15,
            'warning_checks' => 8,
            'failed_checks' => 4,
            'status_label' => 'Fair score',
            'save_to_history' => true,
            'audit_payload' => [],
            'scanned_at' => now()->subHour(),
        ]);

        ToolScan::query()->create([
            'tool_key' => ToolSettings::LAUNCH_READINESS_KEY,
            'result_token' => 'latest-history-scan-token',
            'submitted_url' => 'https://example.com',
            'normalized_url' => 'https://example.com',
            'final_url' => 'https://example.com',
            'final_host' => 'example.com',
            'launch_score' => 92,
            'seo_score' => 95,
            'ai_score' => 90,
            'trust_score' => 88,
            'passed_checks' => 32,
            'warning_checks' => 2,
            'failed_checks' => 0,
            'status_label' => 'Excellent score',
            'save_to_history' => true,
            'audit_payload' => [],
            'scanned_at' => now(),
        ]);

        $response = $this->get(route('launch-readiness.history', ['toolSlug' => $slug]));

        $response->assertOk();
        $history = $response->viewData('history');

        $this->assertSame(1, $history->count());
        $this->assertSame(1, $history->total());
        $this->assertSame('latest-history-scan-token', $history->items()[0]->result_token);
        $response->assertSee('92');

        $this->get(route('launch-readiness.history', ['toolSlug' => $slug, 'filter' => 'errors']))
            ->assertOk()
            ->assertViewHas('history', fn ($history) => $history->isEmpty());
    }

    public function test_launch_readiness_history_can_sort_by_highest_score_then_latest_scan(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);

        foreach ([
            ['token' => 'lower-score', 'url' => 'https://lower.test/?tag=a&tag=b&ref=old#details', 'score' => 70, 'scanned_at' => now()],
            ['token' => 'older-high-score', 'url' => 'https://older.test', 'score' => 95, 'scanned_at' => now()->subHour()],
            ['token' => 'newer-high-score', 'url' => 'https://newer.test', 'score' => 95, 'scanned_at' => now()->subMinute()],
        ] as $scan) {
            ToolScan::query()->create([
                'tool_key' => ToolSettings::LAUNCH_READINESS_KEY,
                'result_token' => $scan['token'],
                'submitted_url' => $scan['url'],
                'normalized_url' => $scan['url'],
                'final_url' => $scan['url'],
                'final_host' => parse_url($scan['url'], PHP_URL_HOST),
                'launch_score' => $scan['score'],
                'seo_score' => $scan['score'],
                'ai_score' => $scan['score'],
                'trust_score' => $scan['score'],
                'passed_checks' => 1,
                'warning_checks' => 0,
                'failed_checks' => 0,
                'status_label' => 'Test score',
                'save_to_history' => true,
                'audit_payload' => [],
                'scanned_at' => $scan['scanned_at'],
            ]);
        }

        $response = $this->get(route('launch-readiness.history', ['toolSlug' => $slug, 'sort' => 'score']));

        $response->assertOk();
        $response->assertSee('Highest score');
        $referrer = parse_url(config('app.url'), PHP_URL_HOST);
        $response->assertSee('href="https://lower.test/?tag=a&amp;tag=b&amp;ref='.$referrer.'#details"', false);
        $this->assertSame(
            ['newer-high-score', 'older-high-score', 'lower-score'],
            collect($response->viewData('history')->items())->pluck('result_token')->all(),
        );

        $list = $this->get(route('launch-readiness.history', [
            'toolSlug' => $slug,
            'view' => 'list',
            'filter' => 'high',
            'sort' => 'score',
            'q' => '.test',
        ]));

        $list->assertOk()
            ->assertViewHas('viewMode', 'list')
            ->assertSee('View report')
            ->assertSee('Visit site')
            ->assertSee('q=.test&amp;sort=score&amp;filter=high', false);
        $this->assertSame(
            ['newer-high-score', 'older-high-score'],
            $list->viewData('history')->pluck('result_token')->all(),
        );
    }

    public function test_authenticated_tool_user_can_view_dashboard(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $user = ToolUser::query()->create([
            'name' => 'Quazi Hameem Mahmud',
            'email' => 'qhameemb@gmail.com',
        ]);

        ToolScan::query()->create([
            'tool_user_id' => $user->id,
            'tool_key' => ToolSettings::LAUNCH_READINESS_KEY,
            'result_token' => 'dashboard-history-scan-token',
            'submitted_url' => 'https://example.com',
            'normalized_url' => 'https://example.com',
            'final_url' => 'https://example.com',
            'final_host' => 'example.com',
            'launch_score' => 85,
            'seo_score' => 88,
            'ai_score' => 81,
            'trust_score' => 80,
            'passed_checks' => 28,
            'warning_checks' => 10,
            'failed_checks' => 1,
            'status_label' => 'Good score',
            'save_to_history' => true,
            'audit_payload' => [],
            'scanned_at' => now(),
        ]);

        $response = $this->actingAs($user, 'tool_user')
            ->get(route('launch-readiness.dashboard', ['toolSlug' => $slug]));

        $response->assertOk();
        $response->assertSee('Recent Tests');
        $response->assertSee('Remaining today');
        $response->assertSee('https://example.com');
        $response->assertSee('qhameemb@gmail.com');
    }

    public function test_claimed_guest_scans_are_shown_on_dashboard(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $userAgent = 'LaunchReadinessTestAgent';
        $sessionId = 'launch-readiness-guest-session';
        $request = Request::create('/', 'GET', server: [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => $userAgent,
        ]);
        $session = app('session')->driver();
        $session->setId($sessionId);
        $session->start();
        $request->setLaravelSession($session);

        $guestHash = app(LaunchReadinessGuestSession::class)->hash($request);

        ToolScan::query()->create([
            'tool_key' => ToolSettings::LAUNCH_READINESS_KEY,
            'result_token' => 'guest-dashboard-scan-token',
            'submitted_url' => 'https://guest-example.com',
            'normalized_url' => 'https://guest-example.com',
            'final_url' => 'https://guest-example.com',
            'final_host' => 'guest-example.com',
            'guest_hash' => $guestHash,
            'launch_score' => 79,
            'seo_score' => 80,
            'ai_score' => 74,
            'trust_score' => 78,
            'passed_checks' => 24,
            'warning_checks' => 8,
            'failed_checks' => 2,
            'status_label' => 'Good score',
            'save_to_history' => false,
            'audit_payload' => [],
            'scanned_at' => now(),
        ]);

        $user = ToolUser::query()->create([
            'name' => 'Signed In User',
            'email' => 'signin@example.com',
        ]);

        app(LaunchReadinessGuestSession::class)->claimScansForUser($user, $request);

        $scan = ToolScan::query()->where('result_token', 'guest-dashboard-scan-token')->firstOrFail();

        $this->assertSame($user->id, $scan->tool_user_id);
        $this->assertNull($scan->guest_hash);

        $dashboardResponse = $this->actingAs($user, 'tool_user')
            ->get(route('launch-readiness.dashboard', ['toolSlug' => $slug]));

        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee('https://guest-example.com');
    }

    public function test_tool_user_can_update_profile_settings(): void
    {
        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $user = ToolUser::query()->create([
            'name' => 'Old Name',
            'email' => 'old@example.com',
        ]);

        $this->actingAs($user, 'tool_user')
            ->patch(route('launch-readiness.settings.profile.update', ['toolSlug' => $slug]), [
                'name' => 'New Name',
                'email' => 'qhameemb@gmail.com',
            ])
            ->assertRedirect(route('launch-readiness.settings', ['toolSlug' => $slug, 'tab' => 'profile']));

        $user->refresh();

        $this->assertSame('New Name', $user->name);
        $this->assertSame('qhameemb@gmail.com', $user->email);
        $this->assertTrue($user->isAdmin());
    }

    public function test_admin_tool_user_can_update_dashboard_branding(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $user = ToolUser::query()->create([
            'name' => 'Admin User',
            'email' => 'qhameemb@gmail.com',
        ]);

        $response = $this->actingAs($user, 'tool_user')
            ->patch(route('launch-readiness.dashboard.branding.update', ['toolSlug' => $slug]), [
                'site_name' => 'Website Launch Checker',
                'tool_slug' => 'website-launch-checker',
                'homepage_h1' => 'Check if your website is ready to launch',
                'homepage_title_tag' => 'Free Website Launch Checker | Audit Your Site Before You Launch',
                'homepage_meta_description' => 'Use this free Website Launch Checker to audit your site before launch. Check SEO, trust, technical issues, and AI visibility in minutes.',
                'public_scans_h1' => 'Community Website Scans',
                'public_scans_title_tag' => 'Community Scan Results',
                'public_scans_meta_description' => 'Explore website scans shared by the community.',
                'font_url' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;700&display=swap',
                'font_size' => 15,
                'font_color' => '#1f2937',
                'background_color' => '#f3f4f6',
                'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
                'favicon' => UploadedFile::fake()->image('favicon.png', 32, 32),
                'og_image' => UploadedFile::fake()->image('og-image.png', 1200, 630),
                'public_scans_og_image' => UploadedFile::fake()->image('public-scans.png', 1200, 630),
            ]);

        $response->assertRedirect(route('launch-readiness.settings', ['toolSlug' => 'website-launch-checker', 'tab' => 'branding']));

        $settings = json_decode(Storage::disk('local')->get('settings.json'), true);
        $branding = $settings['tools'][ToolSettings::LAUNCH_READINESS_KEY]['branding'] ?? [];

        $this->assertSame('Website Launch Checker', $branding['site_name'] ?? null);
        $this->assertSame('website-launch-checker', $settings['tools'][ToolSettings::LAUNCH_READINESS_KEY]['slug'] ?? null);
        $this->assertSame('Check if your website is ready to launch', $branding['homepage_h1'] ?? null);
        $this->assertSame('Free Website Launch Checker | Audit Your Site Before You Launch', $branding['homepage_title_tag'] ?? null);
        $this->assertSame('Use this free Website Launch Checker to audit your site before launch. Check SEO, trust, technical issues, and AI visibility in minutes.', $branding['homepage_meta_description'] ?? null);
        $this->assertSame('https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;700&display=swap', $branding['font_url'] ?? null);
        $this->assertSame('Manrope', $branding['font_family'] ?? null);
        $this->assertSame(15, $branding['font_size'] ?? null);
        $this->assertSame('#1f2937', $branding['font_color'] ?? null);
        $this->assertSame('#f3f4f6', $branding['background_color'] ?? null);
        $this->assertNotEmpty($branding['logo_path'] ?? null);
        $this->assertNotEmpty($branding['favicon_path'] ?? null);
        $this->assertNotEmpty($branding['og_image_path'] ?? null);
        $this->assertSame($branding['logo_path'], $branding['generated_icons']['source_logo_path'] ?? null);
        $this->assertNotEmpty($branding['generated_icons']['favicon_16'] ?? null);
        $this->assertNotEmpty($branding['generated_icons']['favicon_32'] ?? null);
        $this->assertNotEmpty($branding['generated_icons']['apple_touch_icon'] ?? null);
        $this->assertNotEmpty($branding['generated_icons']['android_chrome_192'] ?? null);
        $this->assertNotEmpty($branding['generated_icons']['android_chrome_512'] ?? null);
        $this->assertNotEmpty($branding['generated_icons']['manifest'] ?? null);
        Storage::disk('public')->assertExists($branding['logo_path']);
        Storage::disk('public')->assertExists($branding['favicon_path']);
        Storage::disk('public')->assertExists($branding['og_image_path']);
        Storage::disk('public')->assertExists($branding['generated_icons']['favicon_16']);
        Storage::disk('public')->assertExists($branding['generated_icons']['favicon_32']);
        Storage::disk('public')->assertExists($branding['generated_icons']['apple_touch_icon']);
        Storage::disk('public')->assertExists($branding['generated_icons']['android_chrome_192']);
        Storage::disk('public')->assertExists($branding['generated_icons']['android_chrome_512']);
        Storage::disk('public')->assertExists($branding['generated_icons']['manifest']);

        $dashboardResponse = $this->actingAs($user, 'tool_user')
            ->get(route('launch-readiness.settings', ['toolSlug' => 'website-launch-checker', 'tab' => 'branding']));

        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee('Project Branding');
        $dashboardResponse->assertSee('Website Launch Checker');
        $dashboardResponse->assertSee('/tools/website-launch-checker');
        $dashboardResponse->assertSee('Check if your website is ready to launch');
        $dashboardResponse->assertSee('Public Scans SEO');
        $dashboardResponse->assertSee('Community Scan Results');
        $dashboardResponse->assertSee('fonts.googleapis.com/css2?family=Manrope', false);

        $homepageResponse = $this->get(route('launch-readiness.index', ['toolSlug' => 'website-launch-checker']));
        $homepageResponse->assertOk();
        $homepageResponse->assertSee('Website Launch Readiness Checker');
        $homepageResponse->assertSee('Free Website Launch Checker | Audit Your Site Before You Launch', false);
        $homepageResponse->assertSee('Use this free Website Launch Checker to audit your site before launch. Check SEO, trust, technical issues, and AI visibility in minutes.', false);
        $homepageResponse->assertSee(Storage::url($branding['og_image_path']), false);
        $homepageResponse->assertDontSee('Community Scan Results');

        Storage::disk('public')->assertExists($branding['public_scans_og_image_path']);
        $this->get(route('launch-readiness.history', ['toolSlug' => 'website-launch-checker']))
            ->assertOk()
            ->assertSee('<title>Community Scan Results</title>', false)
            ->assertSee('<meta name="description" content="Explore website scans shared by the community.">', false)
            ->assertSee('Community Website Scans')
            ->assertSee(Storage::url($branding['public_scans_og_image_path']), false);
    }

    public function test_non_admin_tool_user_cannot_update_dashboard_branding(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $slug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $user = ToolUser::query()->create([
            'name' => 'Regular User',
            'email' => 'member@example.com',
        ]);

        $this->actingAs($user, 'tool_user')
            ->patch(route('launch-readiness.dashboard.branding.update', ['toolSlug' => $slug]), [
                'site_name' => 'Should Not Save',
                'font_size' => 16,
                'font_color' => '#161616',
                'background_color' => '#f5f5f4',
            ])
            ->assertForbidden();
    }
}
