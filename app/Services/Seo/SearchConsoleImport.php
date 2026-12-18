<?php

namespace App\Services\Seo;

use Google\Client;
use Google\Service\SearchConsole;
use Google\Service\SearchConsole\SearchAnalyticsQueryRequest;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SearchConsoleImport
{
    public static function credentials(): ?string
    {
        $path = config('services.search_console.credentials') ?: config('analytics.service_account_credentials_json');

        return is_string($path) && is_file($path) && is_readable($path) ? $path : null;
    }

    public function sync(string $path): int
    {
        $client = new Client;
        $client->setAuthConfig($path);
        $client->setScopes([SearchConsole::WEBMASTERS_READONLY]);
        $client->setHttpClient(new \GuzzleHttp\Client(['timeout' => 60, 'connect_timeout' => 10]));

        return $this->fetch(new SearchConsole($client));
    }

    public function fetch(SearchConsole $console): int
    {
        $end = now('America/Los_Angeles')->subDays(3);
        $start = $end->copy()->subDays(27)->toDateString();
        $response = $console->searchanalytics->query(
            config('services.search_console.property'),
            new SearchAnalyticsQueryRequest([
                'dimensions' => ['query'],
                'startDate' => $start,
                'endDate' => $end->toDateString(),
                'rowLimit' => 25000,
                'type' => 'web',
                'dataState' => 'final',
            ])
        );
        $rows = [];
        foreach ($response->getRows() ?? [] as $row) {
            $rows[] = [$row->getKeys()[0], $row->getClicks(), $row->getImpressions(), $row->getPosition()];
        }

        return $this->replace($rows, 'API', $start, $end->toDateString());
    }

    public function csv(string $path, string $start, string $end): int
    {
        $file = new \SplFileObject($path);
        $file->setCsvControl(',', '"', '');
        $header = array_map(fn ($h) => strtolower(trim((string) $h, "\xEF\xBB\xBF \t")), $file->fgetcsv());
        $columns = array_flip($header);
        $query = $columns['top queries'] ?? $columns['query'] ?? $columns['queries'] ?? null;
        if ($query === null || ! isset($columns['clicks'], $columns['impressions'])) {
            throw new InvalidArgumentException('Upload the English Queries.csv export with clicks and impressions.');
        }
        $rows = [];
        while (! $file->eof()) {
            $line = $file->fgetcsv();
            if (! $line || $line === [null]) {
                continue;
            }
            if (count($line) !== count($header) || count($rows) >= 25000 || ! mb_check_encoding($line, 'UTF-8')) {
                throw new InvalidArgumentException('Invalid CSV row or more than 25,000 rows.');
            }
            $rows[] = [$line[$query], $line[$columns['clicks']], $line[$columns['impressions']], isset($columns['position']) ? $line[$columns['position']] : null];
        }

        return $this->replace($rows, 'CSV', $start, $end);
    }

    private function replace(array $rows, string $source, string $start, string $end): int
    {
        $queries = [];
        foreach ($rows as [$query, $clicks, $impressions, $position]) {
            $term = SearchTerm::normalize($query);
            if ($term === null) {
                continue;
            }
            foreach ([$clicks, $impressions] as $number) {
                if (! ctype_digit((string) $number) || strlen((string) $number) > 12) {
                    throw new InvalidArgumentException('Clicks and impressions must be whole numbers.');
                }
            }
            if ($clicks > $impressions || ($position !== null && (! is_numeric($position) || $position < 0 || $position > 1000000))) {
                throw new InvalidArgumentException('Check clicks, impressions and position in the export.');
            }
            $prior = $queries[$term] ?? null;
            if ($prior) {
                $position = $position !== null && $prior['position'] !== null
                    ? ($prior['position'] * $prior['impressions'] + $position * $impressions) / max(1, $prior['impressions'] + $impressions)
                    : null;
                $clicks += $prior['clicks'];
                $impressions += $prior['impressions'];
            }
            $queries[$term] = compact('term', 'clicks', 'impressions', 'position');
        }
        if (! $queries) {
            throw new InvalidArgumentException('No usable queries. The previous import was preserved.');
        }

        DB::transaction(function () use ($queries, $source, $start, $end) {
            DB::table('seo_search_queries')->delete();
            foreach (array_chunk($queries, 100) as $batch) {
                DB::table('seo_search_queries')->insert($batch);
            }
            DB::table('seo_search_imports')->insert([
                'property' => config('services.search_console.property'),
                'source' => $source,
                'start_date' => $start,
                'end_date' => $end,
                'query_count' => count($queries),
                'imported_at' => now(),
            ]);
        });

        return count($queries);
    }
}
