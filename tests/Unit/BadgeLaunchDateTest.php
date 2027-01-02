<?php

namespace Tests\Unit;

use App\Services\BadgeService;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BadgeLaunchDateTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[DataProvider('validLaunchDates')]
    public function test_badge_launch_accepts_allowed_dates(string $date, bool $isAdmin): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-16 12:00:00', 'UTC'));

        $resolved = app(BadgeService::class)->resolveBadgeLaunchDate($date, $isAdmin);

        $this->assertSame($date.' 07:00:00', $resolved->format('Y-m-d H:i:s'));
    }

    public static function validLaunchDates(): array
    {
        return [
            'next Monday' => ['2026-07-20', false],
            'later Monday' => ['2026-08-10', false],
            'admin Friday' => ['2026-08-14', true],
        ];
    }

    public function test_badge_launch_rejects_every_other_day_for_regular_users(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-16 12:00:00', 'UTC'));

        foreach (range(21, 26) as $day) {
            try {
                app(BadgeService::class)->resolveBadgeLaunchDate("2026-07-{$day}");
                $this->fail("Non-Monday {$day} was accepted");
            } catch (\InvalidArgumentException $exception) {
                $this->assertStringContainsString('Monday', $exception->getMessage());
            }
        }
    }

    public function test_badge_launch_rejects_dates_before_next_monday(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-16 12:00:00', 'UTC'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('starting from next Monday');

        app(BadgeService::class)->resolveBadgeLaunchDate('2026-07-19');
    }

    public function test_badge_launch_rejects_dates_beyond_365_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-16 12:00:00', 'UTC'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('within the next 365 days');

        app(BadgeService::class)->resolveBadgeLaunchDate('2027-07-17');
    }
}
