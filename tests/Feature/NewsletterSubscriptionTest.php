<?php

use App\Jobs\SyncNewsletterSubscriberToEmailOctopus;
use App\Models\NewsletterSubscriber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config()->set('services.emailoctopus.api_key', 'test-api-key');
    config()->set('services.emailoctopus.list_id', 'list-456');
    config()->set('services.emailoctopus.base_url', 'https://emailoctopus.test/api/1.6');
});

it('shows the public newsletter page', function () {
    $this->get(route('newsletter.index'))
        ->assertOk()
        ->assertSee('The best software, delivered.');
});

it('shows compact signup forms in the sidebar and mobile footer', function () {
    $this->get(route('about'))
        ->assertOk()
        ->assertSee('name="source" value="sidebar"', false)
        ->assertSee('name="source" value="mobile_footer"', false);
});

it('records consent and queues an EmailOctopus sync', function () {
    Queue::fake();

    $this->post(route('newsletter.store'), [
        'email' => 'Reader@Example.com',
        'first_name' => ' Reader ',
        'consent' => '1',
        'company' => '',
        'source' => 'sidebar',
    ])->assertRedirect()->assertSessionHas('newsletter_success');

    $subscriber = NewsletterSubscriber::firstOrFail();

    expect($subscriber->email)->toBe('reader@example.com')
        ->and($subscriber->first_name)->toBe('Reader')
        ->and($subscriber->status)->toBe('pending')
        ->and($subscriber->source)->toBe('sidebar')
        ->and($subscriber->consented_at)->not->toBeNull();

    Queue::assertPushed(SyncNewsletterSubscriberToEmailOctopus::class, fn ($job) => $job->newsletterSubscriberId === $subscriber->id);
});

it('requires valid consent and rejects the honeypot', function () {
    Queue::fake();

    $this->post(route('newsletter.store'), [
        'email' => 'reader@example.com',
        'company' => 'Spam Ltd',
    ])->assertSessionHasErrorsIn('newsletter', ['company', 'consent']);

    expect(NewsletterSubscriber::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('syncs a subscriber to EmailOctopus', function () {
    Http::fake([
        'https://emailoctopus.test/api/1.6/lists/list-456/contacts' => Http::response([
            'id' => 'contact-123',
            'status' => 'PENDING',
        ], 201),
    ]);

    $subscriber = NewsletterSubscriber::create([
        'email' => 'reader@example.com',
        'first_name' => 'Reader',
        'status' => 'pending',
        'source' => 'newsletter_page',
        'consented_at' => now(),
    ]);

    (new SyncNewsletterSubscriberToEmailOctopus($subscriber->id))->handle(app(\App\Services\EmailOctopusNewsletterService::class));

    expect($subscriber->fresh()->status)->toBe('synced')
        ->and($subscriber->fresh()->provider_contact_id)->toBe('contact-123');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === 'https://emailoctopus.test/api/1.6/lists/list-456/contacts'
        && $request['api_key'] === 'test-api-key'
        && $request['email_address'] === 'reader@example.com'
        && $request['fields']['FirstName'] === 'Reader'
        && ! isset($request['status']));
});

it('uses only the account email for signed-in subscriptions', function () {
    Queue::fake();
    $user = \App\Models\User::factory()->create();
    $this->actingAs($user)->get(route('newsletter.index'))->assertOk()
        ->assertSee($user->email)->assertDontSee('id="newsletter-email-newsletter_page"', false);
    $this->post(route('newsletter.store'), [
        'email' => 'another@example.com', 'source' => 'home_top', 'consent' => '1',
    ])->assertSessionHas('newsletter_success');
    expect(NewsletterSubscriber::sole()->email)->toBe(strtolower($user->email));
});

it('handles an existing EmailOctopus contact without changing its subscription status', function () {
    Http::fakeSequence()->push(['error' => ['code' => 'MEMBER_EXISTS_WITH_EMAIL_ADDRESS']], 409)
        ->push(['id' => 'existing']);
    $subscriber = new NewsletterSubscriber(['email' => 'reader@example.com']);
    expect(app(\App\Services\EmailOctopusNewsletterService::class)->subscribe($subscriber))->toBe('existing');
    Http::assertSent(fn ($request) => $request->method() === 'PUT' && ! isset($request['status']));
});

it('positions newsletter forms in the weekly feed and keeps product details free of forms', function () {
    $products = \App\Models\Product::factory()->count(21)->create(['published_at' => now()]);
    $home = $this->get(route('home'))->assertOk()
        ->assertSee('>Subscribe</a>', false)
        ->assertDontSee('newsletter-email-sidebar')
        ->assertDontSee('newsletter-email-mobile_footer');
    foreach (['home_top' => 5, 'home_lower' => 20] as $slot => $rank) {
        $home->assertSee('newsletter-email-'.$slot);
        expect(substr_count(explode('newsletter-email-'.$slot, $home->getContent())[0], 'data-facets='))->toBe($rank);
    }
    $this->get(route('products.show', $products->first()->slug))->assertOk()
        ->assertSee('>Subscribe</a>', false)->assertSee('>Newsletter</a>', false)
        ->assertDontSee('newsletter-email-');
    $this->actingAs(\App\Models\User::factory()->create())->get(route('home'))->assertOk()
        ->assertDontSee('>Subscribe</a>', false)->assertDontSee('newsletter-email-home_top')
        ->assertSee('name="source" value="home_top"', false);
});

it('places a signup after fifth ranked product on last week’s archive', function () {
    $date = now()->subWeek();
    \App\Models\Product::factory()->count(6)->create(['published_at' => $date]);
    $response = $this->get(route('products.byWeek', [$date->isoWeekYear(), $date->isoWeek()]))
        ->assertOk()->assertSee('newsletter-email-last_week');
    expect(substr_count(explode('newsletter-email-last_week', $response->getContent())[0], 'data-facets='))->toBe(5);
});
