<?php

use App\Services\AnalyticsService;
use App\Services\DomainRatingService;
use App\Support\ProductPublishSchedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('agent:warm-discovery', function () {
    app(\App\Services\Markdown\Discovery::class)->documents();
})->purpose('Pre-generate the public LLM discovery documents');

Schedule::command('agent:warm-discovery')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

Schedule::command('ai-crawlers:import')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Laravel 12 loads scheduled tasks from this file. Check due products every
// minute so a delayed cron invocation still publishes every overdue product.
Schedule::command('products:publish-scheduled')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('sitemap:generate')->daily();

Schedule::command('sitemap:generate-alternatives')
    ->dailyAt(ProductPublishSchedule::getPublishTime())
    ->withoutOverlapping();

Schedule::command('reminders:send-deadline')->everyMinute();
Schedule::command('badge:verify')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('auth:prune-magic-links')->daily();

Schedule::command('products:discover')
    ->dailyAt('04:30')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('agent:refresh')->dailyAt('05:00')->withoutOverlapping();

Artisan::command('pricing:refresh-visitors', function (AnalyticsService $analytics) {
    $visitors = $analytics->fetchMonthlyVisitors();

    if ($visitors === null) {
        $this->warn('Google Analytics visitor data is unavailable.');

        return;
    }

    Cache::put(AnalyticsService::MONTHLY_VISITORS_CACHE_KEY, $visitors, now()->addDays(7));
})->purpose('Refresh the cached 30-day visitor count for Pricing');

Schedule::command('pricing:refresh-visitors')->daily()->withoutOverlapping();

Artisan::command('seo:refresh-domain-rating', function (DomainRatingService $domainRating) {
    if (! $domainRating->refresh()) {
        $this->error('Unable to refresh the Ahrefs Domain Rating. Check AHREFS_API_KEY, APP_URL, and API availability.');

        return 1;
    }

    $this->info('Ahrefs Domain Rating refreshed.');

    return 0;
})->purpose('Refresh the cached Ahrefs Domain Rating for the site');

Schedule::command('seo:refresh-domain-rating')
    ->cron('15 5-23 * * *')
    ->when(fn () => filled(config('services.ahrefs.api_key')) && ! app(DomainRatingService::class)->refreshedToday())
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('directories:refresh-dr')
    ->dailyAt('05:30')
    ->when(fn () => filled(config('services.ahrefs.api_key')))
    ->withoutOverlapping()
    ->onOneServer();

Artisan::command('seo:check-catalog', function (\App\Services\Seo\CatalogChecks $checks) {
    $this->info($checks->refresh().' search terms checked.');
})->purpose('Check recent site searches against the current catalog');

Artisan::command('seo:sync-search-console', function (\App\Services\Seo\SearchConsoleImport $import) {
    if (! $path = $import::credentials()) {
        $this->warn('Search Console credentials unavailable. Use Queries.csv or configure GSC_CREDENTIALS_PATH.');
        return 1;
    }
    $this->info($import->sync($path).' queries imported.');
})->purpose('Refresh the last 28 complete days of Google web queries');

Schedule::command('seo:check-catalog')->dailyAt('02:15')->withoutOverlapping()->onOneServer();
Schedule::command('seo:sync-search-console')->dailyAt('03:15')
    ->when(fn () => (bool) config('services.search_console.credentials'))
    ->withoutOverlapping()->onOneServer();

Artisan::command('newsletter:draft {week?}', function (\App\Services\WeeklyNewsletter $generator) {
    try {
        $date = $this->argument('week') ? \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $this->argument('week')) : now()->subWeek();
        $issue = $generator->generate($date);
        $this->info(route('admin.newsletters.edit', $issue));
    } catch (\Illuminate\Validation\ValidationException $e) {
        $this->warn($e->getMessage());
    }
})->purpose('Prepare the previous Monday–Sunday newsletter for review, without sending');

Schedule::command('newsletter:draft')->weeklyOn(1, '09:00')->timezone('America/New_York')->withoutOverlapping()->onOneServer();

Schedule::call(function () {
    \App\Models\NewsletterIssue::whereNotNull('campaign_id')->where('sent_at', '>', now()->subDays(29))
        ->each(function ($issue) {
            try {
                app(\App\Services\EmailOctopusCampaigns::class)->sync($issue, $issue->campaign_id);
            } catch (Throwable $e) {
                report($e);
            }
        });
})->name('newsletter:refresh-reports')->dailyAt('07:15')->withoutOverlapping()->onOneServer();
