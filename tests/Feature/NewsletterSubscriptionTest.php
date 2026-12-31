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

it('keeps the header link without generic sidebar or footer forms', function () {
    $this->get(route('about'))
        ->assertOk()
        ->assertDontSee('name="source" value="sidebar"', false)
        ->assertDontSee('name="source" value="mobile_footer"', false);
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
    expect(app(\App\Services\EmailOctopusNewsletterService::class)->subscribe($subscriber)['id'])->toBe('existing');
    Http::assertSent(fn ($request) => $request->method() === 'PUT' && ! isset($request['status']));
});

it('places the newsletter after the fifth product and keeps product details free of forms', function () {
    $products = \App\Models\Product::factory()->count(21)->create(['published_at' => now()]);
    $home = $this->get(route('home'))->assertOk()
        ->assertSeeInOrder(['data-rank="5"', 'newsletter-email-home_top', 'data-rank="6"'], false)
        ->assertDontSee('newsletter-email-mobile_footer');
    expect(substr_count($home->getContent(), 'id="newsletter-email-home_top"'))->toBe(1);
    $this->get(route('products.show', $products->first()->slug))->assertOk()
        ->assertSee('>Subscribe</a>', false)->assertSee('>Newsletter</a>', false)
        ->assertDontSee('newsletter-email-');
    $this->actingAs(\App\Models\User::factory()->create())->get(route('home'))->assertOk()
        ->assertDontSee('>Subscribe</a>', false)->assertDontSee('newsletter-email-weekly_list')
        ->assertSee('name="source" value="home_top"', false);
});

it('places a signup after the fifth ranked product on last week’s archive', function () {
    $date = now()->subWeek();
    \App\Models\Product::factory()->count(6)->create(['published_at' => $date]);
    $response = $this->get(route('products.byWeek', [$date->isoWeekYear(), $date->isoWeek()]))
        ->assertOk()->assertSee('newsletter-email-weekly_list');
    expect(substr_count(explode('newsletter-email-weekly_list', $response->getContent())[0], 'data-facets='))->toBe(5);
});

it('keeps short lists free of signup forms', function () {
    \App\Models\Product::factory()->count(4)->create(['published_at' => now()]);
    $this->get(route('home'))->assertOk()->assertSee('weekly-subscribe')->assertDontSee('newsletter-email-home_top');
});

it('tracks device and hides the form only after confirmation', function () {
    Queue::fake();
    $this->post(route('newsletter.store'), [
        'email' => 'subscriber@example.com', 'consent' => '1', 'source' => 'blog_index', 'device' => 'mobile',
    ])->assertSessionHasNoErrors();
    $subscriber = NewsletterSubscriber::sole();
    expect($subscriber->source)->toBe('blog_index:mobile');
    Http::fake(['*' => Http::response(['id' => '123', 'status' => 'SUBSCRIBED'])]);
    (new SyncNewsletterSubscriberToEmailOctopus($subscriber->id))->handle(app(\App\Services\EmailOctopusNewsletterService::class));
    $this->get(route('newsletter.index'))->assertOk();
    $this->get(route('newsletter.index'))->assertOk()->assertDontSee('name="source"', false)->assertSee('subscribed to the weekly newsletter');
});

it('refreshes a previously pending confirmation without resubscribing the reader', function () {
    Queue::fake();
    $subscriber = NewsletterSubscriber::create([
        'email' => 'pending@example.com', 'status' => 'synced', 'consented_at' => now()->subDay(),
        'provider_contact_id' => 'pending-id', 'synced_at' => now()->subHours(2),
    ]);
    $this->withSession(['newsletter_subscriber_id' => $subscriber->id])
        ->get(route('newsletter.index'))->assertOk()->assertSee('id="email"', false);
    Queue::assertPushed(\App\Jobs\RefreshNewsletterStatus::class);
    Http::fakeSequence()->push(['status' => 'SUBSCRIBED'])->push(['status' => 'UNSUBSCRIBED']);
    $job = new \App\Jobs\RefreshNewsletterStatus($subscriber->id);
    $job->handle(app(\App\Services\EmailOctopusNewsletterService::class));
    expect($subscriber->refresh()->status)->toBe('confirmed');
    $job->handle(app(\App\Services\EmailOctopusNewsletterService::class));
    expect($subscriber->refresh()->status)->toBe('synced');
    Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
});
