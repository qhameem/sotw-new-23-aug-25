<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\RelatedProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UseCaseAlternativesTest extends TestCase
{
    use RefreshDatabase;

    private const EVIDENCE = 'Turn meeting recordings into written transcripts.';

    private function useCase(string $name): Category
    {
        $case = Category::factory()->create(['name' => $name]);
        $case->types()->attach(\App\Models\Type::firstOrCreate(['name' => 'Use Case']));

        return $case;
    }

    public function test_primary_follows_membership_and_additional_overlap_improves_rank(): void
    {
        $first = $this->useCase('Transcription');
        $second = $this->useCase('Summaries');
        [$source, $weak, $strong] = Product::factory()->count(3)->create(['tagline' => 'Same text', 'description' => 'Same text']);
        $source->syncListingCategories([$first->id, $second->id]);
        $strong->syncListingCategories([$first->id, $second->id]);
        $weak->syncListingCategories([$first->id]);
        $this->assertSame([$strong->id, $weak->id], app(RelatedProductService::class)->getAlternatives($source)->pluck('id')->all());
        $source->syncListingCategories([$second->id]);
        $this->assertSame($second->id, $source->fresh()->primary_use_case_id);
        $source->syncListingCategories([]);
        $this->assertNull($source->fresh()->primary_use_case_id);
    }

    public function test_only_public_same_use_case_products_fill_automatic_alternative_slots(): void
    {
        $transcribe = $this->useCase('transcribe-meetings');
        $schedule = $this->useCase('schedule-meetings');
        $tag = Category::factory()->create(['name' => 'Meetings']);

        $transcriptAttributes = [
            'primary_use_case_id' => $transcribe->id,
            'name' => 'Meeting Transcript',
            'tagline' => self::EVIDENCE,
            'product_page_tagline' => self::EVIDENCE,
            'description' => self::EVIDENCE,
        ];
        $source = Product::factory()->create($transcriptAttributes);
        $sameCase = Product::factory()->count(2)->create($transcriptAttributes);
        $differentCase = Product::factory()->create(['primary_use_case_id' => $schedule->id]);
        $unassigned = Product::factory()->create();
        $unpublished = Product::factory()->create(['primary_use_case_id' => $transcribe->id, 'is_published' => false]);
        $unapproved = Product::factory()->create(['primary_use_case_id' => $transcribe->id, 'approved' => false]);

        foreach ([$source, $sameCase[0], $sameCase[1], $differentCase, $unassigned, $unpublished, $unapproved] as $product) {
            $product->syncListingCategories(array_filter([$tag->id, $product->primary_use_case_id]));
        }

        $service = app(RelatedProductService::class);
        $this->assertEqualsCanonicalizing($sameCase->modelKeys(), $service->getAlternatives($source)->pluck('id')->all());
        $this->assertTrue($service->getAlternatives($unassigned)->isEmpty());

        $url = route('pseo.alternatives', $source);
        $this->assertEqualsCanonicalizing($sameCase->modelKeys(), $this->get($url)->assertOk()
            ->viewData('alternatives')->pluck('id')->all());

        $markdownUrl = $url.'.md';
        $markdown = $this->get($markdownUrl)->assertOk()->assertSee('/product/'.$sameCase[0]->slug, false);
        $this->assertStringContainsString('no-store', $markdown->headers->get('Cache-Control'));

        foreach ($sameCase as $product) {
            $product->syncListingCategories([$schedule->id]);
            $product->forceFill(['primary_use_case_id' => $schedule->id])->save();
        }
        $this->assertTrue($service->getAlternatives($source)->isEmpty());
        $this->assertEqualsCanonicalizing($sameCase->modelKeys(), $service->getAlternatives($differentCase)->pluck('id')->all());
        $this->get($url)->assertOk()->assertSee('No alternatives found yet.')->assertSee('noindex, follow');
        $this->get($markdownUrl)->assertNotFound()
            ->assertDontSee('/product/'.$sameCase[0]->slug, false);

        $source->update(['alternative_product_ids' => [$differentCase->id]]);
        $this->assertSame([$differentCase->id], $service->getAlternatives($source)->pluck('id')->all());
    }

    public function test_removing_use_case_type_reassigns_affected_products(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::create(['name' => 'admin']));
        $first = $this->useCase('Transcription');
        $second = $this->useCase('Summaries');
        $product = Product::factory()->create();
        $product->syncListingCategories([$first->id, $second->id]);

        $this->actingAs($admin)->put(route('admin.categories.update', $first), [
            'name' => $first->name, 'slug' => $first->slug, 'category_types' => [],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($second->id, $product->fresh()->primary_use_case_id);
    }

    public function test_admin_can_choose_only_attached_use_cases(): void
    {
        Queue::fake();
        $admin = User::factory()->create();
        $admin->assignRole(Role::create(['name' => 'admin']));
        $suggested = $this->useCase('transcribe-meetings');
        $other = $this->useCase('schedule-meetings');
        $products = Product::factory()->count(3)->create([
            'approved' => false,
            'is_published' => false,
        ]);

        foreach ($products as $product) {
            $product->syncListingCategories([$suggested->id, $other->id]);
        }
        $this->actingAs($admin)->get(route('admin.product-approvals.index', ['status' => 'pending']))
            ->assertOk()->assertSee('Primary use case')->assertSee($suggested->name);

        foreach ([$suggested->id, $other->id, null] as $index => $caseId) {
            $product = $products[$index];
            $this->post(route('admin.product-approvals.approve', $product), [
                'publish_option' => 'now', 'primary_use_case_id' => $caseId,
            ])->assertRedirect()->assertSessionHasNoErrors();
            $product->refresh();
            $this->assertTrue($product->approved && $product->is_published);
            $this->assertSame($caseId ?? $suggested->id, $product->primary_use_case_id);
        }

        $product = $products[0];
        $editUrl = route('admin.products.use-case.update', $product);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertSee($editUrl);
        $this->patchJson($editUrl, ['primary_use_case_id' => $this->useCase('Unattached')->id])->assertUnprocessable();
        $this->assertSame($suggested->id, $product->fresh()->primary_use_case_id);
        $this->patch($editUrl, ['primary_use_case_id' => $other->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($other->id, $product->fresh()->primary_use_case_id);
        $this->actingAs(User::factory()->create())->patch($editUrl, ['primary_use_case_id' => null])->assertForbidden();
    }
}
