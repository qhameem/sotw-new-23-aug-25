<?php

namespace Tests\Feature;

use App\Jobs\RenderReadinessScan;
use App\Jobs\ScheduleSubmissionReadiness;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSubmissionDraft;
use App\Models\ToolScan;
use App\Models\Type;
use App\Models\User;
use App\Services\BadgeService;
use App\Services\LaunchReadinessAuditService;
use App\Services\ProductSubmissionReadiness;
use App\Support\CategoryTypeRegistry;
use App\Support\ToolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductSubmissionDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduling_failure_is_retried_on_the_render_queue(): void
    {
        Queue::fake();
        $product = Product::factory()->create(['link' => 'https://launch.example.com']);
        $audit = $this->partialMock(LaunchReadinessAuditService::class);
        $audit->shouldReceive('normalizeUrl')->once()->andThrow(new \RuntimeException('Temporary failure'));
        (new ProductSubmissionReadiness($audit))->schedule($product);

        $retry = Queue::pushed(ScheduleSubmissionReadiness::class)->sole();
        $this->assertSame('readiness-render', $retry->queue);
        $this->app->forgetInstance(LaunchReadinessAuditService::class);
        $retry->handle(app(ProductSubmissionReadiness::class));
        $this->assertNotNull($product->fresh()->launch_readiness_scan_id);
        Queue::assertPushed(RenderReadinessScan::class, 1);
    }

    public function test_private_reports_do_not_block_submission_checks_and_public_reports_are_reused(): void
    {
        Queue::fake();
        $product = Product::factory()->create(['link' => 'https://launch.example.com']);
        $service = app(ProductSubmissionReadiness::class);
        $service->schedule($product);
        $private = ToolScan::findOrFail($product->launch_readiness_scan_id);
        $private->update(['status_label' => 'Excellent score']);
        $product->forceFill(['launch_readiness_scan_id' => null])->saveQuietly();

        $service->schedule($product);
        $pending = ToolScan::findOrFail($product->launch_readiness_scan_id);
        $this->assertNotSame($private->id, $pending->id);
        $this->assertFalse($private->fresh()->save_to_history);

        $pending->update(['status_label' => 'Excellent score', 'save_to_history' => true]);
        $product->forceFill(['launch_readiness_scan_id' => null])->saveQuietly();
        $service->schedule($product);
        $this->assertSame($pending->id, $product->fresh()->launch_readiness_scan_id);
        Queue::assertPushed(RenderReadinessScan::class, 2);
    }

    public function test_submission_retries_partial_checks_and_links_to_details_on_failure(): void
    {
        Queue::fake();
        $product = Product::factory()->create(['link' => 'https://launch.example.com']);
        $service = app(ProductSubmissionReadiness::class);
        $service->schedule($product);
        $job = Queue::pushed(RenderReadinessScan::class)->sole();
        $this->assertSame(3, $job->tries);
        $report = $job->scan->audit_payload;
        $report['summary']['partial'] = true;
        $report['status_label'] = 'Partial report';
        $audit = $this->partialMock(LaunchReadinessAuditService::class);
        $audit->shouldReceive('run')->twice()->andReturn($report);
        $job->withFakeQueueInteractions()->handle($audit);
        $job->assertReleased(15);
        $this->assertSame('pending', $service->summary($product)['state']);
        $job->tries = 1;
        $job->handle($audit);
        $summary = $service->summary($product);
        $this->assertSame('incomplete', $summary['state']);
        $this->get($summary['url'])->assertOk();
    }

    public function test_draft_lists_do_not_load_large_payloads(): void
    {
        Role::firstOrCreate(['name' => 'admin']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        ProductSubmissionDraft::create([
            'user_id' => $admin->id,
            'name' => 'Large image draft',
            'payload' => ['logoPreview' => 'data:image/png;base64,'.str_repeat('A', 1024 * 1024)],
        ]);

        $retrievedDrafts = [];
        ProductSubmissionDraft::retrieved(function (ProductSubmissionDraft $draft) use (&$retrievedDrafts) {
            $retrievedDrafts[] = $draft;
        });

        foreach (['products.create', 'admin.product-submission-drafts.index'] as $route) {
            $retrievedDrafts = [];
            $this->actingAs($admin)->get(route($route))
                ->assertOk()
                ->assertSee('Large image draft');

            $this->assertNotEmpty($retrievedDrafts);
            foreach ($retrievedDrafts as $draft) {
                $this->assertArrayNotHasKey('payload', $draft->getAttributes());
            }
        }
    }

    public function test_user_can_autosave_an_unfinished_product_submission(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('product-submission-drafts.store'), [
            'link' => 'https://example.com/product?utm_source=test',
            'name' => 'Example Draft',
            'tagline' => 'Draft tagline',
            'hosting_provider' => 'Vercel',
            'domain_registrar' => 'Example Registrar',
            'description' => '<p>Draft description.</p>',
            'categories' => [1, 2],
            'useCases' => [3],
            'logoPreview' => 'https://cdn.example.com/logo.png',
        ]);

        $response->assertOk()
            ->assertJsonPath('draft.title', 'Example Draft');

        $draft = ProductSubmissionDraft::firstOrFail();

        $this->assertSame($user->id, $draft->user_id);
        $this->assertSame('https://example.com/product', $draft->link);
        $this->assertSame('Example Draft', $draft->name);
        $this->assertSame('Draft tagline', $draft->payload['tagline']);
        $this->assertSame('Vercel', $draft->payload['hosting_provider']);
        $this->assertSame('user_provided', $draft->payload['hosting_details']['status']);
        $this->assertSame('Example Registrar', $draft->payload['domain_registrar']);
    }

    public function test_add_product_page_preloads_selected_unfinished_submission(): void
    {
        $user = User::factory()->create();

        $draft = ProductSubmissionDraft::create([
            'user_id' => $user->id,
            'name' => 'Resume Draft',
            'link' => 'https://resume.example.com',
            'payload' => [
                'name' => 'Resume Draft',
                'link' => 'https://resume.example.com',
                'hosting_provider' => 'Netlify',
                'hosting_details' => ['status' => 'inferred', 'provider' => 'Netlify', 'host' => 'resume.example.com', 'cdn_providers' => [], 'evidence' => []],
                'domain_registrar' => 'Example Registrar',
                'tagline' => 'Resume tagline',
                'tagline_detailed' => 'Resume detailed tagline',
                'description' => '<p>Resume description.</p>',
                'categories' => [11],
                'useCases' => [22],
                'pricing' => [33],
                'tech_stack' => [44],
                'logoPreview' => 'https://cdn.example.com/resume-logo.png',
            ],
            'last_autosaved_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('products.create', ['draft' => $draft->uuid]));

        $response->assertOk();
        $response->assertSee('data-active-draft-id="'.$draft->uuid.'"', false);
        $response->assertSee('Resume Draft');
        $response->assertSee('Netlify');
        $this->assertSame('inferred', $response->viewData('displayData')['hosting_details']['status']);
        $response->assertSee('Example Registrar');
        $response->assertSee('resume.example.com');
    }

    public function test_admin_can_view_and_open_unfinished_submissions_from_all_users(): void
    {
        Role::firstOrCreate(['name' => 'admin']);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $owner = User::factory()->create([
            'name' => 'Draft Owner',
            'email' => 'draft-owner@example.com',
        ]);

        $draft = ProductSubmissionDraft::create([
            'user_id' => $owner->id,
            'name' => 'Other User Draft',
            'link' => 'https://other-user.example.com',
            'payload' => [
                'name' => 'Other User Draft',
                'link' => 'https://other-user.example.com',
            ],
            'last_autosaved_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('products.create'));

        $response->assertOk();
        $response->assertSee('Other User Draft');
        $response->assertSee('Draft Owner');
        $response->assertSee('draft-owner@example.com');
        $this->assertContains(
            route('products.create', ['draft' => $draft->uuid]),
            collect($response->viewData('submissionDrafts'))->pluck('resume_url')->all()
        );

        $this->actingAs($admin)
            ->get(route('products.create', ['draft' => $draft->uuid]))
            ->assertOk()
            ->assertSee('data-active-draft-id="'.$draft->uuid.'"', false);
    }

    public function test_non_admin_cannot_view_or_open_another_users_unfinished_submission(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $draft = ProductSubmissionDraft::create([
            'user_id' => $owner->id,
            'name' => 'Private Draft',
            'payload' => ['name' => 'Private Draft'],
            'last_autosaved_at' => now(),
        ]);

        $this->actingAs($otherUser)
            ->get(route('products.create'))
            ->assertOk()
            ->assertDontSee('Private Draft');

        $this->actingAs($otherUser)
            ->get(route('products.create', ['draft' => $draft->uuid]))
            ->assertNotFound();
    }

    public function test_submitting_a_product_clears_the_matching_unfinished_submission(): void
    {
        Notification::fake();
        Queue::fake();
        Role::firstOrCreate(['name' => 'admin']);
        $this->partialMock(BadgeService::class)->shouldReceive('verifyPlacementUrl')->once()->andReturn(['verified' => true]);

        $user = User::factory()->create();
        [$softwareCategory, $pricingCategory, $useCaseCategory] = $this->createSubmissionCategories();

        $draft = ProductSubmissionDraft::create([
            'user_id' => $user->id,
            'name' => 'Launch Draft',
            'link' => 'https://launch.example.com',
            'payload' => [
                'name' => 'Launch Draft',
                'link' => 'https://launch.example.com',
            ],
            'last_autosaved_at' => now(),
        ]);

        $payload = [
            'name' => 'Launch Draft',
            'tagline' => 'Launch tagline',
            'description' => '<p>Launch description.</p>',
            'link' => 'https://launch.example.com',
            'categories' => [
                $softwareCategory->id,
                $pricingCategory->id,
                $useCaseCategory->id,
            ],
            'submission_type' => 'badge',
            'badge_week_start' => now('UTC')->addWeeks(2)->next('Monday')->toDateString(),
            'draft_uuid' => $draft->uuid,
        ];

        $this->actingAs($user)->postJson(route('products.store'), [
            'badge_week_start' => now('UTC')->next('Monday')->addDay()->toDateString(),
            'is_admin' => true,
        ] + $payload)->assertUnprocessable()->assertJsonValidationErrors('badge_week_start');
        $this->assertDatabaseHas('product_submission_drafts', ['id' => $draft->id]);

        $response = $this->postJson(route('products.store'), $payload);

        $response->assertOk()
            ->assertJson([
                'success' => true,
            ]);

        $this->assertDatabaseHas('products', [
            'name' => 'Launch Draft',
            'link' => 'https://launch.example.com',
        ]);
        $this->assertDatabaseMissing('product_submission_drafts', [
            'id' => $draft->id,
        ]);

        $product = Product::findOrFail($response->json('product_id'));
        $scan = ToolScan::findOrFail($product->launch_readiness_scan_id);
        $this->assertFalse($scan->save_to_history);
        app(ProductSubmissionReadiness::class)->schedule($product);
        Queue::assertPushed(RenderReadinessScan::class, 1);
        $statusUrl = route('products.submission.success', ['product' => $product, 'readiness_status' => 1]);
        $this->get($response->json('redirect_url'))->assertOk()->assertSee('Scan in progress');
        $this->getJson($statusUrl)->assertOk()->assertJsonPath('state', 'pending');

        $report = $scan->audit_payload;
        $report['status_label'] = 'Excellent score';
        $report['launch_score'] = 93;
        $report['passed_checks'] = 29;
        $audit = $this->partialMock(LaunchReadinessAuditService::class);
        $audit->shouldReceive('run')->once()->andReturn($report);
        Queue::pushed(RenderReadinessScan::class)->sole()->handle($audit);
        $this->assertTrue($scan->fresh()->save_to_history);
        app(ProductSubmissionReadiness::class)->schedule($product);
        Queue::assertPushed(RenderReadinessScan::class, 1);

        $toolSlug = app(ToolSettings::class)->slug(ToolSettings::LAUNCH_READINESS_KEY);
        $reportUrl = route('launch-readiness.results.show', ['toolSlug' => $toolSlug, 'toolScan' => $scan]);
        $this->getJson($statusUrl)->assertOk()->assertJsonPath('score', 93)->assertJsonPath('url', $reportUrl);
        $this->get($response->json('redirect_url'))->assertOk()->assertSee('View full report')->assertSee($reportUrl);
        $this->get(route('launch-readiness.history', ['toolSlug' => $toolSlug]))
            ->assertOk()->assertSee('launch.example.com');
    }

    public function test_admin_submission_persists_optional_providers(): void
    {
        Notification::fake();
        Queue::fake();
        Role::firstOrCreate(['name' => 'admin']);

        $user = User::factory()->create();
        $user->assignRole('admin');
        [$softwareCategory, $pricingCategory, $useCaseCategory] = $this->createSubmissionCategories();

        $draft = ProductSubmissionDraft::create([
            'user_id' => $user->id,
            'name' => 'Launch Draft',
            'link' => 'https://launch.example.com',
            'payload' => [
                'name' => 'Launch Draft',
                'link' => 'https://launch.example.com',
            ],
            'last_autosaved_at' => now(),
        ]);

        $response = $this->actingAs($user)->postJson(route('products.store'), [
            'name' => 'Launch Draft',
            'tagline' => 'Launch tagline',
            'hosting_provider' => 'Vercel',
            'hosting_details' => [
                'status' => 'inferred', 'provider' => 'Vercel', 'host' => 'launch.example.com',
                'cdn_providers' => [],
                'evidence' => [
                    ['type' => 'cname', 'value' => 'cname.vercel-dns.com', 'provider' => 'Vercel', 'role' => 'platform'],
                    // Multipart form submissions omit nullable provider keys.
                    ['type' => 'rdap', 'value' => 'Unrecognized network', 'role' => 'infrastructure'],
                ],
            ],
            'domain_registrar' => 'Example Registrar',
            'description' => '<p>Launch description.</p>',
            'link' => 'https://launch.example.com',
            'categories' => [
                $softwareCategory->id,
                $pricingCategory->id,
                $useCaseCategory->id,
            ],
            'submission_type' => 'free',
            'draft_uuid' => $draft->uuid,
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
            ]);

        $this->assertDatabaseHas('products', [
            'hosting_provider' => 'Vercel',
            'domain_registrar' => 'Example Registrar',
            'name' => 'Launch Draft',
            'link' => 'https://launch.example.com',
        ]);
        $this->assertSame('inferred', \App\Models\Product::where('name', 'Launch Draft')->firstOrFail()->hosting_details['status']);
        $this->assertSame(90, \App\Models\Product::where('name', 'Launch Draft')->firstOrFail()->hosting_details['confidence']);
        $this->assertDatabaseMissing('product_submission_drafts', [
            'id' => $draft->id,
        ]);
    }

    private function createSubmissionCategories(): array
    {
        $softwareType = Type::create([
            'name' => CategoryTypeRegistry::primaryNameFor(CategoryTypeRegistry::SOFTWARE),
        ]);
        $pricingType = Type::create([
            'name' => CategoryTypeRegistry::primaryNameFor(CategoryTypeRegistry::PRICING),
        ]);
        $useCaseType = Type::create([
            'name' => CategoryTypeRegistry::primaryNameFor(CategoryTypeRegistry::USE_CASE),
        ]);

        $softwareCategory = Category::factory()->create();
        $pricingCategory = Category::factory()->create();
        $useCaseCategory = Category::factory()->create();

        $softwareCategory->types()->attach($softwareType);
        $pricingCategory->types()->attach($pricingType);
        $useCaseCategory->types()->attach($useCaseType);

        return [$softwareCategory, $pricingCategory, $useCaseCategory];
    }
}
