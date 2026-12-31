<?php

use App\Models\NewsletterIssue;
use App\Models\Product;
use App\Models\User;
use App\Services\WeeklyNewsletter;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo(now()->parse('2026-12-25 14:00:00'));
    Http::preventStrayRequests();
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::findOrCreate('admin'));
    $this->issue = app(WeeklyNewsletter::class)->generate(now()->subWeek());
});

it('keeps previews private and requires fresh review for every export', function () {
    $issue = $this->issue;
    $preview = route('admin.newsletters.preview', $issue);
    $public = route('newsletter.published', '2026-12-14');
    $this->get($public)->assertNotFound();
    $this->get($preview)->assertRedirect();
    $this->actingAs(User::factory()->create())->get($preview)->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.newsletters.index'))->assertOk()->assertSee('Newsletters');
    $this->get(route('admin.newsletters.edit', $issue))->assertOk()->assertSee('Saved preview');
    $this->get($preview)->assertOk()->assertSee('Ultramock')->assertSee('utm_campaign=weekly_2026_51');
    $this->get(route('admin.newsletters.export', $issue))->assertForbidden();
    $this->post(route('admin.newsletters.approve', $issue), ['revision' => 1, 'reviewed' => 'on'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get(route('admin.newsletters.export', $issue))->assertOk()->assertSee('{{UnsubscribeURL}}', false)->assertSee('{{SenderInfo}}', false)->assertSee('{{RewardsURL}}', false)->assertDontSee('data-newsletter-signup');
    $this->get($public)->assertNotFound();
    $this->put(route('admin.newsletters.update', $issue), ['revision' => 1] + $issue->content)->assertStatus(409);
    $this->put(route('admin.newsletters.update', $issue), ['revision' => 2, 'heading' => 'New heading'] + $issue->content)->assertSessionHasNoErrors();
    $this->get(route('admin.newsletters.export', $issue))->assertForbidden();
    $this->artisan('newsletter:draft')->assertSuccessful();
    expect(NewsletterIssue::sole()->content['heading'])->toBe('New heading');
    Http::assertNothingSent();
});

it('rejects duplicate products and arbitrary substitutions', function () {
    $this->actingAs($this->admin);
    $data = $this->issue->content;
    $data['picks'][1] = $data['picks'][0];
    $data['alternative'] = 'not-in-this-week';
    $this->put(route('admin.newsletters.update', $this->issue), $data + ['revision' => 1])->assertSessionHasErrors(['picks.1.slug', 'alternative']);
});

it('generates from the last full week and excludes previously sent picks', function () {
    $this->travelTo(now()->parse('2027-01-04 10:00:00'));
    $launches = Product::factory()->count(6)->create(['published_at' => now()->subDays(4), 'is_promoted' => false]);
    Product::factory()->create(['published_at' => now()->subDays(9)]);
    $this->issue->update(['sent_at' => now()->subDays(3), 'content' => ['picks' => [['slug' => $launches[0]->slug]]]]);
    $this->artisan('newsletter:draft')->assertSuccessful();
    $new = NewsletterIssue::where('week', '2026-12-28')->sole();
    expect($new->content['picks'])->toHaveCount(5);
    expect(array_keys($new->candidates))->toEqualCanonicalizing($launches->skip(1)->pluck('slug')->all());
    expect($new->html())->toContain('/week/2026/53');
});

it('publishes only when the matching EmailOctopus campaign is sent and saves link reports', function () {
    $issue = $this->issue;
    $issue->update(['approved_at' => now()->subHour()]);
    $id = (string) Str::uuid();
    config(['services.emailoctopus.api_key' => 'test-key', 'services.emailoctopus.list_id' => 'weekly-list']);
    $campaign = ['name' => $issue->campaignName(), 'subject' => $issue->content['subject'], 'to' => ['weekly-list'], 'sent_at' => now()->toIso8601String()];
    $url = "https://api.emailoctopus.com/campaigns/$id";
    Http::fake([
        'https://api.emailoctopus.com/campaigns?*' => Http::response(['data' => [['id' => $id, 'status' => 'sent'] + $campaign]]),
        $url => Http::sequence()->push(['status' => 'draft'] + $campaign)->push(['status' => 'sent'] + $campaign),
        "$url/reports/summary" => Http::response(['sent' => 12, 'clicked' => ['unique' => 2]]),
        "$url/reports/links" => Http::response(['data' => [['url' => 'https://softwareontheweb.com/product/ultramock', 'clicked_total' => 3, 'clicked_unique' => 2]]]),
    ]);
    $this->actingAs($this->admin);
    $this->post(route('admin.newsletters.sync', $issue), ['campaign_id' => $id])->assertSessionHasErrors('campaign_id');
    expect($issue->refresh()->sent_at)->toBeNull();
    $this->post(route('admin.newsletters.sync', $issue), [])->assertSessionHasNoErrors();
    expect($issue->refresh()->report['links'][0]['clicked_unique'])->toBe(2);
    $this->get(route('newsletter.published', '2026-12-14'))->assertOk()->assertSee('Ultramock')->assertSee('newsletter_issue');
    $this->get(route('newsletter.archive'))->assertOk()->assertSee($issue->content['subject'])->assertSee('newsletter_archive');
    $this->get(route('admin.newsletters.edit', $issue))->assertOk()->assertSee('Campaign performance');
    $this->get(route('admin.newsletters.export', $issue))->assertForbidden();
    Http::assertSentCount(5);
    Http::assertNotSent(fn ($request) => $request->method() !== 'GET' || ! $request->hasHeader('Authorization', 'Bearer test-key'));
});

it('addresses test mail only to the reviewing administrator', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp']);
    Illuminate\Support\Facades\Mail::shouldReceive('html')->once()->withArgs(function ($html, $configure) {
        $email = new Symfony\Component\Mime\Email;
        $configure(new Illuminate\Mail\Message($email));

        return count($email->getTo()) === 1 && $email->getTo()[0]->getAddress() === $this->admin->email
            && str_contains($html, 'Ultramock') && ! str_contains($html, '{{UnsubscribeURL}}');
    })->andReturn(true);
    $this->actingAs($this->admin)->post(route('admin.newsletters.test', $this->issue), ['email' => 'external@example.com'])->assertSessionHas('notice');
    expect($this->issue->refresh()->status())->toBe('Draft');
});

it('refuses to publish a sent campaign for a different list', function () {
    $issue = $this->issue;
    $issue->update(['approved_at' => now()->subHour()]);
    $id = (string) Str::uuid();
    config(['services.emailoctopus.api_key' => 'test-key', 'services.emailoctopus.list_id' => 'weekly-list']);
    Http::fake(["https://api.emailoctopus.com/campaigns/$id" => Http::response([
        'name' => $issue->campaignName(), 'subject' => $issue->content['subject'], 'to' => ['other'],
        'status' => 'sent', 'sent_at' => now()->toIso8601String(),
    ])]);
    $this->actingAs($this->admin)->post(route('admin.newsletters.sync', $issue), ['campaign_id' => $id])->assertSessionHasErrors('campaign_id');
    expect($issue->refresh()->sent_at)->toBeNull();
    Http::assertSentCount(1);
});

it('renders one featured screenshot and handles a single pick without artwork', function () {
    $issue = $this->issue;
    $html = $issue->html('export');
    expect($html)->toContain('Pick of the week', 'Four more finds', 'Free plan available', 'Hit reply')
        ->not->toContain('Quick tip', 'Compare Ultramock', $issue->content['preheader']);
    expect(substr_count($html, '<img '))->toBe(1);
    $issue->content = ['picks' => [$issue->content['picks'][2]]] + $issue->content;
    expect($issue->html())->toContain('Describe The Image')->not->toContain('<img ', 'more finds');
});
