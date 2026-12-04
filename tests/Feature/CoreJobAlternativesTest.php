<?php

namespace Tests\Feature;

use App\Http\Controllers\ProductController;
use App\Models\Category;
use App\Models\CoreJob;
use App\Models\Product;
use App\Models\ProductSubmissionDraft;
use App\Models\User;
use App\Services\BadgeService;
use App\Services\DescriptionRewriterService;
use App\Services\FactExtractorService;
use App\Services\ListingAiClient;
use App\Services\LogoExtractorService;
use App\Services\ProductSourceCollector;
use App\Services\RelatedProductService;
use App\Services\TaglineRewriterService;
use App\Services\TechStackDetectorService;
use Database\Seeders\CoreJobSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CoreJobAlternativesTest extends TestCase
{
    use RefreshDatabase;

    private const EVIDENCE = 'Turn meeting recordings into written transcripts.';

    private const PRIVATE_NOTE = 'These are submitter notes.';

    public function test_seeding_keeps_taxonomy_edits_and_leaves_existing_listings_unassigned(): void
    {
        $product = Product::factory()->create();
        $this->seed(CoreJobSeeder::class);
        $count = CoreJob::count();
        $job = CoreJob::whereSlug('transcribe-meetings')->firstOrFail();
        $job->update(['name' => 'Transcribe recorded meetings']);

        $this->seed(CoreJobSeeder::class);

        $this->assertDatabaseCount('core_jobs', $count);
        $this->assertSame('Transcribe recorded meetings', $job->fresh()->name);
        $this->assertNull($product->fresh()->primary_core_job_id);
    }

    public function test_only_public_same_job_products_fill_automatic_alternative_slots(): void
    {
        $this->seed(CoreJobSeeder::class);
        $transcribe = CoreJob::whereSlug('transcribe-meetings')->firstOrFail();
        $schedule = CoreJob::whereSlug('schedule-meetings')->firstOrFail();
        $tag = Category::factory()->create(['name' => 'Meetings']);

        $transcriptAttributes = [
            'primary_core_job_id' => $transcribe->id,
            'name' => 'Meeting Transcript',
            'tagline' => self::EVIDENCE,
            'product_page_tagline' => self::EVIDENCE,
            'description' => self::EVIDENCE,
        ];
        $source = Product::factory()->create($transcriptAttributes);
        $sameJob = Product::factory()->count(2)->create($transcriptAttributes);
        $differentJob = Product::factory()->create(['primary_core_job_id' => $schedule->id]);
        $pendingSuggestion = Product::factory()->create([
            'core_job_suggestion' => ['slug' => $transcribe->slug, 'excerpt' => self::EVIDENCE],
        ]);
        $unpublished = Product::factory()->create(['primary_core_job_id' => $transcribe->id, 'is_published' => false]);
        $unapproved = Product::factory()->create(['primary_core_job_id' => $transcribe->id, 'approved' => false]);

        foreach ([$source, $sameJob[0], $differentJob, $pendingSuggestion, $unpublished, $unapproved] as $product) {
            $product->categories()->attach($tag);
        }

        $service = app(RelatedProductService::class);
        $this->assertEqualsCanonicalizing($sameJob->modelKeys(), $service->getAlternatives($source)->pluck('id')->all());
        $this->assertTrue($service->getAlternatives($pendingSuggestion)->isEmpty());

        $url = route('pseo.alternatives', $source);
        $this->assertEqualsCanonicalizing($sameJob->modelKeys(), $this->get($url)->assertOk()
            ->viewData('alternatives')->pluck('id')->all());

        $markdownUrl = $url.'.md';
        $markdown = $this->get($markdownUrl)->assertOk()->assertSee('/product/'.$sameJob[0]->slug, false);
        $this->assertStringContainsString('no-store', $markdown->headers->get('Cache-Control'));

        foreach ($sameJob as $product) {
            $product->forceFill(['primary_core_job_id' => $schedule->id])->save();
        }
        $this->assertTrue($service->getAlternatives($source)->isEmpty());
        $this->assertEqualsCanonicalizing($sameJob->modelKeys(), $service->getAlternatives($differentJob)->pluck('id')->all());
        $this->get($url)->assertOk()->assertSee('No alternatives found yet.')->assertSee('noindex, follow');
        $this->get($markdownUrl)->assertNotFound()
            ->assertDontSee('/product/'.$sameJob[0]->slug, false);

        $source->update(['alternative_product_ids' => [$differentJob->id]]);
        $this->assertSame([$differentJob->id], $service->getAlternatives($source)->pluck('id')->all());
    }

    public static function classificationResults(): array
    {
        return [
            'valid' => ['transcribe-meetings', self::EVIDENCE, false, true],
            'unknown job' => ['made-up-job', self::EVIDENCE, false, false],
            'invented quote' => ['transcribe-meetings', 'An invented quote', false, false],
            'submitter note as quote' => ['transcribe-meetings', self::PRIVATE_NOTE, false, false],
            'no clear match' => [null, null, false, false],
            'AI unavailable' => [null, null, true, false],
        ];
    }

    #[DataProvider('classificationResults')]
    public function test_autofill_suggestion_is_optional_and_survives_draft_resume(
        ?string $slug,
        ?string $excerpt,
        bool $failed,
        bool $valid,
    ): void {
        $this->seed(CoreJobSeeder::class);
        Queue::fake();
        Role::firstOrCreate(['name' => 'admin']);
        Http::fake(['*' => Http::response('<html><body>'.self::EVIDENCE.'</body></html>')]);
        $this->mock(ProductSourceCollector::class, fn ($mock) => $mock->shouldReceive('collect')->once()
            ->andReturn(self::EVIDENCE."\n\nSource: Additional resources\n".self::PRIVATE_NOTE));
        $this->mock(FactExtractorService::class, fn ($mock) => $mock->shouldReceive('extract')->andReturn(['platforms' => []]));
        $this->mock(TaglineRewriterService::class, function ($mock) {
            $mock->shouldReceive('rewriteFromFacts')->andReturn('Create written transcripts from recorded team conversations');
            $mock->shouldReceive('listingProvider')->andReturn(null);
        });
        $this->mock(DescriptionRewriterService::class, function ($mock) {
            $mock->shouldReceive('generateFromFacts')->andReturn([
                'summary' => self::EVIDENCE, 'features' => [], 'best_for' => '', 'not_for' => '', 'faq' => [],
            ]);
            $mock->shouldReceive('listingProvider')->andReturn(null);
        });
        $this->mock(LogoExtractorService::class, fn ($mock) => $mock->shouldReceive('extract')->andReturn([]));
        $this->mock(TechStackDetectorService::class, fn ($mock) => $mock->shouldReceive('detect')->andReturn([]));
        $this->mock(ListingAiClient::class, function ($mock) use ($slug, $excerpt, $failed) {
            $mock->shouldReceive('prompt')->with('seo_fields_prompt.txt', \Mockery::type('array'))->andReturn('seo prompt');
            $mock->shouldReceive('json')->with('seo prompt')->andReturn([
                'seo_title' => 'Transcript tool for recorded meetings and conversations',
                'meta_description' => 'Create written records of calls.',
            ]);
            $mock->shouldReceive('prompt')->with('category_classification_prompt.txt', \Mockery::type('array'))->andReturn('category prompt');
            $mock->shouldReceive('json')->with('category prompt')->andReturn([
                'categories' => [], 'use_cases' => [], 'best_for' => [], 'pricing' => [], 'platforms' => [],
                'suggestions' => ['categories' => [], 'use_cases' => []],
            ]);
            $mock->shouldReceive('json')->once()->withArgs(function ($prompt, $budget, $task) {
                return str_contains($prompt, 'transcribe-meetings')
                    && str_contains($prompt, 'schedule-meetings')
                    && str_contains($prompt, self::EVIDENCE)
                    && ! str_contains($prompt, self::PRIVATE_NOTE)
                    && $task === 'classification';
            })->andReturnUsing(function () use ($slug, $excerpt, $failed) {
                if ($failed) {
                    throw new \RuntimeException('Provider unavailable');
                }

                return compact('slug', 'excerpt');
            });
        });

        $link = 'https://8.8.8.8';
        $expected = $valid ? compact('slug', 'excerpt') : null;
        $response = app(ProductController::class)->processUrl(Request::create('/', 'POST', [
            'url' => $link, 'name' => 'Transcript tool',
        ]));
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame('ready', $response->getData(true)['generation_status']);
        $this->assertSame($expected, $response->getData(true)['core_job_suggestion']);

        $this->partialMock(BadgeService::class)->shouldReceive('verifyPlacementUrl')->once()->andReturn(['verified' => true]);
        $user = User::factory()->create();
        $jobId = CoreJob::whereSlug('transcribe-meetings')->value('id');
        $draftResponse = $this->actingAs($user)->postJson(route('product-submission-drafts.store'), [
            'link' => $link,
            'core_job_suggestion' => ['slug' => 'fake', 'excerpt' => 'Submitted evidence'],
        ])->assertOk();
        $uuid = $draftResponse->json('draft_uuid');
        $this->assertSame($expected, ProductSubmissionDraft::whereUuid($uuid)->firstOrFail()->payload['core_job_suggestion']);

        Cache::forget('product_listing:'.hash('sha256', Product::normalizeLink($link)));
        $this->postJson(route('products.store'), [
            'name' => 'Transcript tool',
            'tagline' => 'Turn conversations into text',
            'link' => $link,
            'categories' => [Category::factory()->create()->id],
            'draft_uuid' => $uuid,
            'badge_week_start' => now('UTC')->addWeeks(2)->next('Monday')->toDateString(),
            'primary_core_job_id' => $jobId,
            'core_job_suggestion' => ['slug' => 'fake', 'excerpt' => 'Submitted evidence'],
        ])->assertSuccessful();

        $product = Product::whereLink(Product::normalizeLink($link))->firstOrFail();
        $this->assertSame($expected, $product->core_job_suggestion);
        $this->assertNull($product->primary_core_job_id);
        $this->assertDatabaseMissing('core_jobs', ['slug' => 'made-up-job']);
    }

    public function test_admin_can_accept_change_clear_and_edit_approved_jobs(): void
    {
        $this->seed(CoreJobSeeder::class);
        Queue::fake();
        $admin = User::factory()->create();
        $admin->assignRole(Role::create(['name' => 'admin']));
        $suggested = CoreJob::whereSlug('transcribe-meetings')->firstOrFail();
        $other = CoreJob::whereSlug('schedule-meetings')->firstOrFail();
        $products = Product::factory()->count(3)->create([
            'approved' => false,
            'is_published' => false,
            'core_job_suggestion' => ['slug' => $suggested->slug, 'excerpt' => self::EVIDENCE],
        ]);

        $this->actingAs($admin)->get(route('admin.product-approvals.index', ['status' => 'pending']))
            ->assertOk()->assertSee(self::EVIDENCE)->assertSee('value="'.$suggested->id.'" title="'.$suggested->definition.'" selected', false);

        foreach ([$suggested->id, $other->id, null] as $index => $jobId) {
            $product = $products[$index];
            $this->post(route('admin.product-approvals.approve', $product), [
                'publish_option' => 'now', 'primary_core_job_id' => $jobId,
            ])->assertRedirect()->assertSessionHasNoErrors();
            $product->refresh();
            $this->assertTrue($product->approved && $product->is_published);
            $this->assertSame($jobId, $product->primary_core_job_id);
            $this->assertNull($product->core_job_suggestion);
        }

        $product = $products[0];
        $editUrl = route('admin.products.core-job.update', $product);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertSee($editUrl);
        $this->patchJson($editUrl, ['primary_core_job_id' => 999999])->assertUnprocessable();
        $this->assertSame($suggested->id, $product->fresh()->primary_core_job_id);
        $this->patch($editUrl, ['primary_core_job_id' => $other->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($other->id, $product->fresh()->primary_core_job_id);
        $this->actingAs(User::factory()->create())->patch($editUrl, ['primary_core_job_id' => null])->assertForbidden();
    }
}
