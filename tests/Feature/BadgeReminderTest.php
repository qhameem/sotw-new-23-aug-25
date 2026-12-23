<?php

namespace Tests\Feature;

use App\Jobs\VerifyBadgePlacement;
use App\Mail\BadgeWarningMail;
use App\Models\Product;
use App\Models\User;
use App\Services\BadgeService;
use App\Services\BadgeVerificationManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BadgeReminderTest extends TestCase
{
    use RefreshDatabase;

    private function listing(?int $age = null): Product
    {
        return Product::factory()->create([
            'link' => 'https://93.184.216.34/demo',
            'submission_type' => 'badge',
            'approved' => true,
            'is_published' => false,
            'published_at' => now()->subDays(100),
            'badge_verified' => false,
            'badge_warning_sent_at' => $age ? now()->subDays($age) : null,
        ]);
    }

    public function test_reminders_and_suspension_cover_all_automatic_checks(): void
    {
        $this->freezeSecond();
        Mail::fake();
        Http::fake(['*' => Http::response('Missing')]);
        $p = $this->listing();
        $start = now();
        foreach ([0, 3, 7, 14] as $index => $day) {
            if ($day) {
                $this->travelTo($start->copy()->addDays($day)->subMinute());
                $this->artisan('products:publish-scheduled')->assertSuccessful();
                Mail::assertSent(BadgeWarningMail::class, $index);
            }
            $this->travelTo($start->copy()->addDays($day));
            $this->artisan('products:publish-scheduled')->assertSuccessful();
            $this->artisan('products:publish-scheduled')->assertSuccessful();
            Mail::assertSent(BadgeWarningMail::class, $index + 1);
            Mail::assertSent(BadgeWarningMail::class, fn ($mail) => $mail->reminderDay === $day
                && $mail->hasTo($p->user->email) && str_contains($mail->render(), 'Reverify badge'));
        }
        $this->assertTrue($p->refresh()->badgeChecksPaused());
        $count = $p->badgeVerificationAttempts()->count();
        $this->travel(30)->days();
        Queue::fake();
        $this->artisan('badge:verify')->assertSuccessful();
        Queue::assertNotPushed(VerifyBadgePlacement::class);
        (new VerifyBadgePlacement($p))->handle(app(BadgeVerificationManager::class));
        $this->artisan('products:publish-scheduled')->assertSuccessful();
        $this->assertSame($count, $p->badgeVerificationAttempts()->count());
        Mail::assertSent(BadgeWarningMail::class, 4);
    }

    public function test_legacy_failures_get_one_final_notice_and_owner_can_resume(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response('Missing')]);
        $p = $this->listing(90);
        $this->artisan('products:publish-scheduled')->assertSuccessful();
        Mail::assertSent(BadgeWarningMail::class, 1);
        Mail::assertSent(BadgeWarningMail::class, fn ($mail) => $mail->reminderDay === 14);
        $url = route('products.reverify-badge', $p);
        $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
        $this->actingAs($p->user)->get(route('products.my'))->assertOk()->assertSee('Reverify badge');
        $this->post($url)->assertSessionHas('badge_status');
        $this->assertTrue($p->refresh()->badgeChecksPaused());
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response('<a href="'.app(BadgeService::class)->getBadgeDestinationUrl().'"><img src="https://softwareontheweb.com/images/badge.png"></a>')]);
        $this->post($url)->assertSessionHas('badge_status');
        $this->assertFalse($p->refresh()->badgeChecksPaused());
        $this->assertNull($p->badge_warning_sent_at);
        $this->assertFalse($p->is_published);
        $this->artisan('products:publish-scheduled')->assertSuccessful();
        $this->assertTrue($p->refresh()->is_published);
        Mail::assertSent(BadgeWarningMail::class, 1);
    }

    public function test_failed_final_send_retries_without_suspending(): void
    {
        Http::fake(['*' => Http::response('Missing')]);
        $p = $this->listing(20);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP unavailable'));
        $this->artisan('products:publish-scheduled')->assertSuccessful();
        $this->assertFalse($p->refresh()->badgeChecksPaused());
        $this->assertNotNull($p->badge_next_check_at);
        $this->travel(61)->minutes();
        Mail::fake();
        $this->artisan('products:publish-scheduled')->assertSuccessful();
        $this->assertTrue($p->refresh()->badgeChecksPaused());
    }
}
