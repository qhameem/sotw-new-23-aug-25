<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Type;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductEditCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_edit_uses_submission_options_and_preserves_hidden_categories(): void
    {
        $owner = User::factory()->create();
        $software = Type::firstOrCreate(['name' => 'Software']);
        $tags = Type::firstOrCreate(['name' => 'Best For']);
        $original = Category::factory()->create(['in_submission_plan' => true]);
        $replacement = Category::factory()->create(['in_submission_plan' => true]);
        $legacy = Category::factory()->create(['in_submission_plan' => false]);
        $tag = Category::factory()->create(['in_submission_plan' => true]);

        $software->categories()->attach([$original->id, $replacement->id, $legacy->id]);
        $tags->categories()->attach($tag->id);

        $product = Product::factory()->create(['user_id' => $owner->id, 'approved' => false]);
        $product->categories()->attach([$original->id, $legacy->id, $tag->id]);

        $this->actingAs($owner);
        $this->get(route('products.my'))->assertOk()
            ->assertSee(route('products.edit', $product))
            ->assertDontSee("save('categories')", false);
        $add = $this->get(route('products.create'))->assertOk();
        $edit = $this->get(route('products.edit', $product))->assertOk()
            ->assertSee('data-curated-submission="true"', false);

        foreach (['regularCategories', 'useCaseCategories', 'pricingCategories', 'bestForCategories', 'platformCategories'] as $group) {
            $this->assertSame($add->viewData($group)->all(), $edit->viewData($group)->all());
        }

        $this->assertSame([$original->id], $edit->viewData('displayData')['current_categories']);

        $this->put(route('products.update', $product), [
            'tagline' => 'Updated tagline',
            'product_page_tagline' => 'Updated tagline',
            'description' => 'Updated description',
            'categories' => [$replacement->id],
        ])->assertRedirect(route('products.my'));

        $this->assertEqualsCanonicalizing(
            [$replacement->id, $legacy->id, $tag->id],
            $product->categories()->allRelatedIds()->all(),
        );
    }

    public function test_admin_edit_uses_the_add_form_picker_and_preserves_hidden_categories(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin'));
        $software = Type::firstOrCreate(['name' => 'Software']);
        $useCases = Type::firstOrCreate(['name' => 'Use Case']);
        $original = Category::factory()->create(['in_submission_plan' => true, 'submit_label' => 'Curated label']);
        $replacement = Category::factory()->create(['in_submission_plan' => true]);
        $legacy = Category::factory()->create(['in_submission_plan' => false]);
        $broadUseCase = Category::factory()->create(['slug' => 'research-summarization']);
        $legacyUseCase = Category::factory()->create(['slug' => 'academic-writing', 'in_submission_plan' => true]);
        $software->categories()->attach([$original->id, $replacement->id, $legacy->id]);
        $useCases->categories()->attach([$broadUseCase->id, $legacyUseCase->id]);

        $product = Product::factory()->create(['approved' => true]);
        $product->categories()->attach([$original->id, $legacy->id, $broadUseCase->id, $legacyUseCase->id]);

        $this->actingAs($admin);
        $add = $this->get(route('products.create'))->assertOk();
        $edit = $this->get(route('admin.products.edit', $product))->assertOk()
            ->assertSee('data-curated-submission="true"', false);

        foreach (['regularCategories', 'useCaseCategories', 'pricingCategories', 'bestForCategories', 'platformCategories'] as $group) {
            $this->assertSame($add->viewData($group)->all(), $edit->viewData($group)->all());
        }

        $this->assertEqualsCanonicalizing(
            [$original->id, $broadUseCase->id],
            $edit->viewData('displayData')['current_categories'],
        );

        $this->put(route('admin.products.update', $product), [
            'name' => $product->name,
            'slug' => $product->slug,
            'link' => $product->link,
            'tagline' => 'Updated tagline',
            'product_page_tagline' => 'Updated tagline',
            'description' => 'Updated description',
            'categories' => [$replacement->id, $broadUseCase->id],
        ])->assertRedirect(route('admin.products.index'));

        $this->assertEqualsCanonicalizing(
            [$replacement->id, $legacy->id, $broadUseCase->id, $legacyUseCase->id],
            $product->categories()->allRelatedIds()->all(),
        );
    }

    public function test_admin_can_see_categories_on_product_edit_page()
    {
        // Create admin role and user
        $adminRole = Role::create(['name' => 'admin']);
        $admin = User::factory()->create();
        $admin->assignRole($adminRole);

        // Create category types
        $categoryType = Type::create(['name' => 'Category']);
        $bestForType = Type::create(['name' => 'Best for']);
        $pricingType = Type::create(['name' => 'Pricing']);

        // Create categories
        $regularCategory = Category::factory()->create(['name' => 'Regular Category']);
        $bestForCategory = Category::factory()->create(['name' => 'Best For Category']);
        $pricingCategory = Category::factory()->create(['name' => 'Pricing Category']);

        // Attach types to categories
        $regularCategory->types()->attach($categoryType);
        $bestForCategory->types()->attach($bestForType);
        $pricingCategory->types()->attach($pricingType);

        // Create product and attach categories
        $product = Product::factory()->create();
        $product->categories()->attach([$regularCategory->id, $bestForCategory->id]);

        // Mock the category_types.json file
        Storage::fake('local');
        $categoryTypesJson = json_encode([
            ['type_id' => $categoryType->id, 'type_name' => 'Category'],
            ['type_id' => $bestForType->id, 'type_name' => 'Best for'],
            ['type_id' => $pricingType->id, 'type_name' => 'Pricing'],
        ]);
        Storage::disk('local')->put('category_types.json', $categoryTypesJson);

        // Act as admin and visit the edit page
        $response = $this->actingAs($admin)->get(route('admin.products.edit', $product));

        // Assertions
        $response->assertStatus(200);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $form = $document->getElementById('product-submit-app');
        $this->assertNotNull($form);
        foreach ([
            'data-regular-categories' => $regularCategory,
            'data-best-for-categories' => $bestForCategory,
            'data-pricing-categories' => $pricingCategory,
        ] as $attribute => $category) {
            $categories = collect(json_decode($form->getAttribute($attribute), true));
            $this->assertTrue($categories->contains(fn ($item) => $item['id'] === $category->id && $item['name'] === $category->name));
        }
    }
}
