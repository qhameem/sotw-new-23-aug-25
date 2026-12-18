<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\SearchLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

function opportunityAdmin(): User
{
    Role::firstOrCreate(['name' => 'admin']);

    return User::factory()->create()->assignRole('admin');
}

it('restricts opportunity reporting and imports to admins', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin/seo-opportunities')->assertForbidden();
    $this->post('/admin/seo-opportunities/import')->assertForbidden();
});

it('distinguishes unknown results from observed zeros and excludes sensitive terms and bots', function () {
    foreach ([['ZeroApp', 0], ['Unmeasured', null], ['a@b.com', 0]] as [$term,$count]) {
        $this->postJson(route('api.search.log'), ['query' => $term, 'result_count' => $count])->assertOk();
    }
    SearchLog::create(['search_term' => 'ScraperTerm', 'user_agent' => 'Googlebot']);
    $this->postJson(route('api.search.log'), ['query' => 'invalid', 'result_count' => -1])->assertUnprocessable();
    $this->actingAs(opportunityAdmin())->get('/admin/seo-opportunities?tab=zero')
        ->assertOk()->assertSee('zeroapp')->assertDontSee('unmeasured')->assertDontSee('a@b.com')->assertDontSee('scraperterm');
});

it('checks legacy searches against products and categories without fabricating historical counts', function () {
    Product::factory()->create(['name' => 'Example', 'link' => 'https://www.known.test/demo', 'approved' => false]);
    Category::factory()->create(['name' => 'Calendars']);
    foreach (['Known.test', 'Absent.test', 'Calendars', 'ABSENT.test'] as $term) {
        DB::table('search_logs')->insert(['search_term' => $term, 'created_at' => now()]);
    }
    $this->artisan('seo:check-catalog')->assertSuccessful();
    $this->assertDatabaseHas('seo_catalog_checks', ['term' => 'known.test', 'missing_product' => false]);
    $this->assertDatabaseHas('seo_catalog_checks', ['term' => 'calendars', 'has_results' => true]);
    $this->assertDatabaseHas('seo_catalog_checks', ['term' => 'absent.test', 'missing_product' => true]);
    expect(SearchLog::whereNotNull('result_count')->count())->toBe(0);
    $this->actingAs(opportunityAdmin())->get('/admin/seo-opportunities?tab=missing')
        ->assertOk()->assertSee('absent.test')->assertDontSee('known.test')->assertViewHas('rows', fn ($rows) => $rows->first()->searches === 2);
});

it('joins normalized Search Console queries, shows Google-only terms and preserves the snapshot on bad imports', function () {
    SearchLog::create(['search_term' => 'ZeroApp', 'result_count' => 0]);
    $this->actingAs(opportunityAdmin());
    $upload = fn ($text) => $this->post('/admin/seo-opportunities/import', [
        'csv' => UploadedFile::fake()->createWithContent('Queries.csv', $text),
        'start' => '2025-01-01', 'end' => '2025-01-28',
    ]);
    $upload("Top queries,Clicks,Impressions,CTR,Position\nZEROAPP,0,1200,0%,8.2\nOther App,3,40,7.5%,3.1")->assertSessionHasNoErrors();
    $this->get('/admin/seo-opportunities?sort=impressions')->assertOk()->assertSee('1,200')->assertDontSee('other app');
    $this->get('/admin/seo-opportunities?tab=google')->assertOk()->assertSee('other app');
    $upload("Query,Clicks,Impressions\nBad,10,1")->assertSessionHasErrors('csv');
    $this->assertDatabaseCount('seo_search_queries', 2);
});

it('loads a dated web snapshot and merges quoted queries using impression-weighted position', function () {
    $resource = Mockery::mock(\Google\Service\SearchConsole\Resource\Searchanalytics::class);
    $console = new \Google\Service\SearchConsole(new \Google\Client);
    $console->searchanalytics = $resource;
    $resource->shouldReceive('query')->once()->with(config('services.search_console.property'), Mockery::on(function ($query) {
        return $query->getDimensions() === ['query'] && $query->getType() === 'web'
            && $query->getDataState() === 'final'
            && $query->getStartDate() === now('America/Los_Angeles')->subDays(30)->toDateString()
            && $query->getEndDate() === now('America/Los_Angeles')->subDays(3)->toDateString();
    }))->andReturn(new \Google\Service\SearchConsole\SearchAnalyticsQueryResponse(['rows' => [
        ['keys' => ['"New app"'], 'clicks' => 2, 'impressions' => 20, 'position' => 3],
        ['keys' => ['New App'], 'clicks' => 0, 'impressions' => 60, 'position' => 7],
    ]]));
    expect(app(\App\Services\Seo\SearchConsoleImport::class)->fetch($console))->toBe(1);
    $this->assertDatabaseHas('seo_search_queries', ['term' => 'new app', 'impressions' => 80, 'clicks' => 2, 'position' => 6]);
});
