<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminProductApprovalTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-10-01 12:00:00');
        Role::findOrCreate('admin');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_failed_badge_filter_and_search_apply_before_pagination(): void
    {
        Product::factory()->create(['name' => 'Failed Target', 'approved' => true, 'is_published' => false, 'published_at' => '2026-10-05 07:00:00', 'submission_type' => 'badge', 'badge_verified' => false, 'badge_consecutive_failures' => 1]);
        Product::factory()->create(['name' => 'Pending Badge', 'approved' => true, 'is_published' => false, 'published_at' => '2026-10-05 07:00:00', 'submission_type' => 'badge', 'badge_verified' => false, 'badge_consecutive_failures' => 0]);
        $this->get(route('admin.product-approvals.index', ['status' => 'failed_badge', 'search' => 'Target', 'per_page' => 999]))
            ->assertOk()->assertSee('Failed Target')->assertDontSee('Pending Badge')
            ->assertSee('Oct 5, 2026')->assertViewHas('perPage', 20);
    }

    public function test_top_bar_scheduled_count_excludes_unverified_badge_submissions(): void
    {
        $scheduled = ['approved' => true, 'is_published' => false, 'published_at' => now()->addWeek()];
        foreach ([
            ['submission_type' => 'badge', 'badge_verified' => true],
            ['submission_type' => 'paid', 'badge_verified' => false],
            ['submission_type' => 'free', 'badge_verified' => false],
            ['submission_type' => 'badge', 'badge_verified' => false, 'badge_consecutive_failures' => 1],
            ['submission_type' => 'badge', 'badge_verified' => false, 'badge_consecutive_failures' => 0],
            ['submission_type' => 'badge', 'badge_verified' => true, 'approved' => false],
            ['submission_type' => 'badge', 'badge_verified' => true, 'is_published' => true],
            ['submission_type' => 'badge', 'badge_verified' => true, 'published_at' => null],
        ] as $attributes) {
            Product::factory()->create(array_merge($scheduled, $attributes));
        }

        $scheduledCount = null;
        View::composer('components.top-bar', function ($view) use (&$scheduledCount) {
            $scheduledCount = $view->getData()['scheduledApprovalCount'];
        });

        $this->get(route('admin.product-approvals.index'))
            ->assertOk()
            ->assertViewHas('scheduledProductsCount', 3)
            ->assertViewHas('shownProductsCount', 1)
            ->assertViewHas('failedBadgeProductsCount', 1)
            ->assertSee('class="approval-summary"', false);

        view('components.top-bar')->render();
        $this->assertSame(3, $scheduledCount);

        $this->get(route('admin.product-approvals.index', ['status' => 'scheduled']))
            ->assertOk()
            ->assertViewHas('approvedProducts', fn ($products) => $products->total() === 3);
    }

    public function test_scheduled_rows_default_to_the_weekly_launch_limit(): void
    {
        Storage::disk('local')->put('settings.json', '{"weekly_launch_limit":30}');
        $scheduled = ['status' => 'scheduled'];

        $response = $this->get(route('admin.product-approvals.index', $scheduled))
            ->assertOk()
            ->assertViewHas('approvedProducts', fn ($products) => $products->perPage() === 30);
        $this->assertMatchesRegularExpression('/<option value="30"\s+selected\s*>30<\/option>/', $response->getContent());

        $this->get(route('admin.product-approvals.index', $scheduled + ['per_page' => 50]))
            ->assertOk()->assertViewHas('perPage', 50);
        $this->get(route('admin.product-approvals.index', ['status' => 'shown']))
            ->assertOk()->assertViewHas('perPage', 20);

        Storage::disk('local')->put('settings.json', '{"weekly_launch_limit":0}');
        $this->get(route('admin.product-approvals.index', $scheduled))
            ->assertOk()->assertViewHas('perPage', 20);
    }

    public function test_scheduled_publish_date_filters_by_utc_day_before_pagination(): void
    {
        $attributes = ['name' => 'Launch candidate', 'approved' => true, 'is_published' => false, 'submission_type' => 'free'];
        $start = Product::factory()->create($attributes + ['published_at' => '2026-10-05 00:00:00']);
        $end = Product::factory()->create($attributes + ['published_at' => '2026-10-05 23:59:59']);
        Product::factory()->count(19)->create($attributes + ['published_at' => '2026-10-05 07:00:00']);
        Product::factory()->create($attributes + ['published_at' => '2026-10-04 23:59:59']);
        Product::factory()->create($attributes + ['published_at' => '2026-10-06 00:00:00']);
        Product::factory()->create(array_replace($attributes, ['name' => 'Different name', 'published_at' => '2026-10-05 07:00:00']));
        $published = Product::factory()->create(array_replace($attributes, ['is_published' => true, 'published_at' => '2026-10-06 07:00:00']));

        $filters = ['status' => 'scheduled', 'scheduled_date' => '2026-10-05', 'search' => 'Launch candidate', 'sort_by' => 'published_at', 'sort_direction' => 'asc'];
        $firstPage = $this->get(route('admin.product-approvals.index', $filters))
            ->assertOk()->assertSee('Publish date · Oct 5, 2026')->viewData('approvedProducts');
        $this->assertSame(21, $firstPage->total());
        $this->assertSame($start->id, $firstPage->first()->id);
        $this->assertStringContainsString('scheduled_date=2026-10-05', $firstPage->nextPageUrl());

        $this->get(route('admin.product-approvals.index', $filters + ['page' => 2]))->assertOk()
            ->assertViewHas('approvedProducts', fn ($products) => $products->pluck('id')->all() === [$end->id]);
        $this->get(route('admin.product-approvals.index', array_replace($filters, ['status' => 'shown'])))->assertOk()
            ->assertViewHas('approvedProducts', fn ($products) => $products->pluck('id')->all() === [$published->id])
            ->assertDontSee('name="scheduled_date"', false);
        $this->get(route('admin.product-approvals.index', array_replace($filters, ['scheduled_date' => '2026-02-30'])))
            ->assertOk()->assertSee('Choose a valid publish date.');
    }

    public function test_submitter_type_filter_separates_admin_and_non_admin_products(): void
    {
        $admin = User::role('admin')->firstOrFail();
        $member = User::factory()->create();
        Product::factory()->create(['name' => 'Admin Product', 'user_id' => $admin->id, 'approved' => true, 'is_published' => true, 'published_at' => now()]);
        Product::factory()->create(['name' => 'Member Product', 'user_id' => $member->id, 'approved' => true, 'is_published' => true, 'published_at' => now()]);

        $this->get(route('admin.product-approvals.index', ['submitter_type' => 'admin']))
            ->assertOk()->assertSee('Admin Product')->assertDontSee('Member Product');

        $this->get(route('admin.product-approvals.index', ['submitter_type' => 'non_admin']))
            ->assertOk()->assertSee('Member Product')->assertDontSee('Admin Product');
    }

    public function test_catalog_defaults_to_non_admin_products_sorted_by_newest_created_date(): void
    {
        $member = User::factory()->create();
        $older = Product::factory()->create(['user_id' => $member->id, 'approved' => true, 'is_published' => true, 'created_at' => now()->subDay(), 'published_at' => now()]);
        $newer = Product::factory()->create(['user_id' => $member->id, 'approved' => true, 'is_published' => true, 'created_at' => now(), 'published_at' => now()->subDay()]);
        Product::factory()->create(['user_id' => User::role('admin')->firstOrFail()->id, 'approved' => true, 'is_published' => true]);

        $response = $this->get(route('admin.product-approvals.index'));
        $response->assertOk()->assertViewHas('submitterType', 'non_admin')->assertViewHas('sortBy', 'created_at')->assertViewHas('sortDirection', 'desc');
        $this->assertSame([$newer->id, $older->id], $response->viewData('approvedProducts')->pluck('id')->all());

        $this->get(route('admin.product-approvals.index', ['submitter_type' => '']))
            ->assertOk()->assertViewHas('submitterType', '')
            ->assertViewHas('approvedProducts', fn ($products) => $products->total() === 3);
    }

    public function test_table_sorting_preserves_submitter_filter(): void
    {
        $member = User::factory()->create();
        $first = Product::factory()->create(['name' => 'Zebra', 'user_id' => $member->id, 'approved' => true, 'is_published' => true, 'created_at' => now()->subDay()]);
        $second = Product::factory()->create(['name' => 'Alpha', 'user_id' => $member->id, 'approved' => true, 'is_published' => true]);
        Product::factory()->create(['name' => 'Admin Only', 'user_id' => User::role('admin')->firstOrFail()->id, 'approved' => true, 'is_published' => true]);

        foreach (['name' => [$second->id, $first->id], 'created_at' => [$first->id, $second->id], 'id' => [$first->id, $second->id]] as $sort => $ids) {
            $response = $this->get(route('admin.product-approvals.index', [
                'submitter_type' => 'non_admin', 'sort_by' => $sort, 'sort_direction' => 'asc',
            ]));
            $response->assertOk();
            $this->assertSame($ids, $response->viewData('approvedProducts')->pluck('id')->all());
            $this->assertStringContainsString('submitter_type=non_admin', $response->viewData('approvedProducts')->url(2));
        }
    }

    public function test_pending_review_opens_by_default_when_products_await_approval(): void
    {
        Product::factory()->create(['name' => 'Awaiting Review', 'approved' => false, 'is_published' => false, 'published_at' => null]);
        Product::factory()->create(['name' => 'Live Catalog Product', 'approved' => true, 'is_published' => true]);

        $this->get(route('admin.product-approvals.index'))
            ->assertOk()->assertViewHas('status', 'pending')
            ->assertSee('Awaiting Review')->assertDontSee('data-approval-table', false);

        $this->get(route('admin.product-approvals.index', ['status' => '']))
            ->assertOk()->assertSee('Live Catalog Product')->assertDontSee('Awaiting Review')
            ->assertSee('data-product-detail', false)->assertSee('data-detail-open', false);

        $this->get(route('admin.product-approvals.index', ['status' => 'shown']))
            ->assertOk()->assertViewHas('status', 'shown')
            ->assertSee('Live Catalog Product')->assertDontSee('Awaiting Review');

        $this->get(route('admin.product-approvals.index', ['status' => 'pending']))
            ->assertOk()->assertSee('Awaiting Review')->assertDontSee('data-approval-table', false);
    }

    public function test_catalog_opens_by_default_when_no_products_await_approval(): void
    {
        Product::factory()->create(['name' => 'Live Catalog Product', 'approved' => true, 'is_published' => true]);

        $this->get(route('admin.product-approvals.index'))
            ->assertOk()->assertViewHas('status', null)
            ->assertSee('Live Catalog Product')->assertSee('data-approval-table', false);
    }

    public function test_admin_can_replace_a_scheduled_product_logo_from_the_table(): void
    {
        Storage::fake('public');
        $product = Product::factory()->create([
            'name' => 'Scheduled Product',
            'approved' => true,
            'is_published' => false,
            'published_at' => now()->addWeek(),
        ]);
        $url = route('admin.products.panel-logo', $product);

        $this->get(route('admin.product-approvals.index', ['status' => 'scheduled']))
            ->assertOk()
            ->assertSee('aria-label="Change logo for Scheduled Product"', false)
            ->assertSee('data-approval-logo-url="'.$url.'"', false);

        $this->postJson($url, [
            'action' => 'upload',
            'logo' => UploadedFile::fake()->image('replacement.png'),
        ])->assertOk()->assertJson(['success' => true]);

        $updated = $product->fresh();
        Storage::disk('public')->assertExists($updated->logo);
        $this->assertFalse($updated->is_published);
        $this->assertTrue($updated->published_at->equalTo($product->published_at));
    }

    public function test_bulk_reschedule_changes_only_selected_approved_products(): void
    {
        $selected = Product::factory()->count(2)->create(['approved' => true, 'is_published' => true, 'published_at' => now()]);
        $untouched = Product::factory()->create(['approved' => true, 'is_published' => true, 'published_at' => now()]);
        $pending = Product::factory()->create(['approved' => false, 'is_published' => false, 'published_at' => null]);
        $this->post(route('admin.product-approvals.bulk-manage'), [
            'products' => [...$selected->pluck('id'), $pending->id], 'action' => 'reschedule', 'published_at' => '2026-10-05',
        ])->assertSessionHas('success', '2 product(s) updated. 1 skipped.');
        foreach ($selected as $product) {
            $this->assertFalse($product->fresh()->is_published);
            $this->assertSame('2026-10-05 07:00:00', $product->fresh()->published_at->format('Y-m-d H:i:s'));
        }
        $this->assertTrue($untouched->fresh()->is_published);
        $this->assertNull($pending->fresh()->published_at);
    }

    public function test_bulk_disapprove_and_invalid_actions(): void
    {
        $product = Product::factory()->create(['approved' => true]);
        $this->post(route('admin.product-approvals.bulk-manage'), ['products' => [$product->id], 'action' => 'delete'])->assertSessionHasErrors('action');
        $this->assertTrue($product->fresh()->approved);
        $this->post(route('admin.product-approvals.bulk-manage'), ['products' => [$product->id], 'action' => 'disapprove'])->assertSessionHas('success');
        $this->assertFalse($product->fresh()->approved);
    }

    public function test_non_admin_cannot_bulk_manage(): void
    {
        $this->actingAs(User::factory()->create())->post(route('admin.product-approvals.bulk-manage'), ['products' => [1], 'action' => 'disapprove'])->assertForbidden();
    }

    public function test_admin_can_delete_pending_scheduled_and_published_products(): void
    {
        foreach ([[false, false], [true, false], [true, true]] as [$approved, $published]) {
            $product = Product::factory()->create([
                'approved' => $approved,
                'is_published' => $published,
                'published_at' => $approved ? now()->addWeek() : null,
            ]);
            $this->get(route('admin.product-approvals.index', $approved ? [] : ['status' => 'pending']))
                ->assertOk()->assertSee(route('admin.product-approvals.destroy', $product), false);
            $this->delete(route('admin.product-approvals.destroy', $product))
                ->assertRedirect(route('admin.product-approvals.index'))
                ->assertSessionHas('success', 'Product deleted successfully.');
            $this->assertDatabaseMissing('products', ['id' => $product->id]);
        }
    }

    public function test_non_admin_cannot_delete_products_from_approvals(): void
    {
        $product = Product::factory()->create();
        $this->actingAs(User::factory()->create())
            ->delete(route('admin.product-approvals.destroy', $product))->assertForbidden();
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }
}
