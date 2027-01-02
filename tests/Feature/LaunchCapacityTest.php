<?php

use App\Models\PaidSubmissionCheckout;
use App\Models\Product;
use App\Models\User;
use App\Services\LaunchCapacity;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(now('UTC')->setDate(2026, 12, 23)->startOfDay());
});

test('only admins can set a nonnegative weekly limit and zero removes the cap', function () {
    $url = route('admin.settings.storeFreeLaunchQueue');
    $user = User::factory()->create();
    $this->actingAs($user)->post($url, ['free_launch_queue_months' => 6, 'weekly_launch_limit' => 2])->assertForbidden();
    Role::firstOrCreate(['name' => 'admin']);
    $user->assignRole('admin');
    $this->get(route('admin.settings.index'))->assertOk()
        ->assertSee('href="#settings-free-launch-queue"', false)
        ->assertSeeText('Launch scheduling')
        ->assertSee('name="weekly_launch_limit"', false);
    $this->post($url, ['free_launch_queue_months' => 6, 'weekly_launch_limit' => -1])->assertSessionHasErrors('weekly_launch_limit');
    foreach ([2, 0] as $limit) {
        $this->post($url, ['free_launch_queue_months' => 6, 'weekly_launch_limit' => $limit])->assertSessionHasNoErrors();
        expect(LaunchCapacity::limit())->toBe($limit);
    }
});

test('a Sunday booking closes the week across years and the card skips consecutive full weeks', function () {
    Storage::disk('local')->put('settings.json', '{"weekly_launch_limit":1}');
    $monday = now('UTC')->next('Monday');
    $this->assertSame('2026-12-28', $monday->toDateString());
    foreach ([6, 7] as $day) {
        $date = $monday->copy()->addDays($day)->endOfDay();
        LaunchCapacity::book($date, 'badge_week_start', fn () => Product::factory()->create([
            'approved' => true, 'is_published' => false, 'published_at' => $date,
        ]));
    }
    Product::factory()->create(['approved' => false, 'published_at' => $monday->copy()->addWeeks(2)]);
    expect(LaunchCapacity::calendar()['next'])->toBe('2027-01-11');
    $this->get(route('home'))->assertOk()->assertSeeTextInOrder(['Next open slot', 'Jan 11 – Jan 17']);
    $this->actingAs(User::factory()->create())->get(route('products.create'))->assertOk()
        ->assertSee('data-launch-calendar=', false)->assertSee('2026-12-28')->assertSee('2027-01-04');
    expect(fn () => LaunchCapacity::book($monday, 'paid_schedule_date', fn () => false))
        ->toThrow(ValidationException::class);
});

test('active checkouts reserve the last spot and cancellation releases it', function () {
    Storage::disk('local')->put('settings.json', '{"weekly_launch_limit":1}');
    $monday = now('UTC')->next('Monday');
    $checkout = LaunchCapacity::book($monday, 'paid_schedule_date', fn () => PaidSubmissionCheckout::create([
        'uuid' => Str::uuid(), 'user_id' => User::factory()->create()->id, 'status' => 'checkout_created',
        'product_name' => 'Test', 'product_link' => 'https://example.com', 'schedule_date' => $monday,
        'amount_cents' => 999, 'currency' => 'usd', 'submission_payload' => [], 'idempotency_key' => Str::uuid(),
    ]));
    expect(fn () => LaunchCapacity::book($monday, 'badge_week_start', fn () => false))->toThrow(ValidationException::class);
    $checkout->update(['status' => 'canceled']);
    expect(LaunchCapacity::calendar()['next'])->toBe($monday->toDateString());
});

test('no open slot is advertised when the whole booking window is full', function () {
    Storage::disk('local')->put('settings.json', '{"weekly_launch_limit":1}');
    $last = now('UTC')->addDays(365);
    for ($date = now('UTC')->next('Monday'); $date->lte($last); $date->addWeek()) {
        Product::factory()->create(['approved' => true, 'published_at' => $date->copy(), 'is_published' => false]);
    }
    expect(LaunchCapacity::calendar()['next'])->toBeNull();
    $this->get(route('home'))->assertOk()->assertSeeTextInOrder(['Next open slot', 'No open weeks']);
});

test('only admins can reschedule a launch outside Monday', function () {
    $owner = User::factory()->create();
    $product = Product::factory()->create([
        'user_id' => $owner->id, 'approved' => true, 'is_published' => false,
        'published_at' => '2027-01-04 07:00:00',
    ]);
    $url = route('promote.update-date');
    $params = ['product_id' => $product->id, 'session_id' => 'test'];
    $this->actingAs($owner)->postJson($url, $params + ['publish_date' => '2027-01-08'])
        ->assertUnprocessable()->assertJsonValidationErrors('publish_date');
    expect($product->fresh()->published_at->toDateString())->toBe('2027-01-04');
    $this->post($url, $params + ['publish_date' => '2027-01-11'])->assertRedirect();
    expect($product->fresh()->published_at->toDateString())->toBe('2027-01-11');

    $approval = route('admin.product-approvals.publish-date.update', $product);
    $this->patch($approval, ['published_at' => '2027-01-08'])->assertForbidden();
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($admin)->patch($approval, ['published_at' => '2027-01-08'])->assertRedirect();
    expect($product->fresh()->published_at->toDateString())->toBe('2027-01-08');
});
