<?php

namespace App\Console\Commands;

use App\Services\AiProviderRoutingService;
use App\Services\DescriptionRewriterService;
use App\Services\FactExtractorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use JsonException;

class CompareListingDescriptions extends Command
{
    protected $signature = 'listing:compare-descriptions
        {fixture : Local JSON file with name, source, and optional facts}
        {--candidate=* : Provider or provider=model. Defaults to gemini and groq}';

    protected $description = 'Replay the same listing source and facts against candidate description models';

    private const MODEL_SETTINGS = [
        'gemini' => 'services.google.gemini_model',
        'groq' => 'services.groq.model',
        'cloudflare' => 'services.cloudflare_ai.model',
        'openrouter' => 'services.openrouter.model',
        'cerebras' => 'services.cerebras.model',
    ];

    public function handle(FactExtractorService $extractor, DescriptionRewriterService $writer, AiProviderRoutingService $router): int
    {
        $path = $this->argument('fixture');
        if (! File::isFile($path) || ! is_readable($path)) {
            $this->error('Provide a readable local JSON fixture.');

            return self::FAILURE;
        }

        try {
            $fixture = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->error('The fixture is not valid JSON.');

            return self::FAILURE;
        }

        if (! is_array($fixture) || ! is_string($fixture['name'] ?? null) || blank($fixture['name'])
            || ! is_string($fixture['source'] ?? null) || blank($fixture['source'])
            || (array_key_exists('facts', $fixture) && ! is_array($fixture['facts']))) {
            $this->error('The fixture needs a name, source text, and optionally a facts object.');

            return self::FAILURE;
        }

        $candidates = [];
        foreach ($this->option('candidate') ?: ['gemini', 'groq'] as $candidate) {
            [$provider, $model] = array_pad(explode('=', $candidate, 2), 2, null);
            if (! array_key_exists($provider, self::MODEL_SETTINGS) || $model === '') {
                $this->error('Unknown candidate: '.$candidate);

                return self::FAILURE;
            }
            $candidates[] = [$provider, $model];
        }

        $facts = $fixture['facts'] ?? $extractor->extract($fixture['source']);
        if ($facts === null) {
            $this->error('Fact extraction failed. Supply saved facts in the fixture.');

            return self::FAILURE;
        }

        $results = [];
        foreach ($candidates as [$provider, $override]) {
            $setting = self::MODEL_SETTINGS[$provider];
            $original = config($setting);
            try {
                if ($override !== null) {
                    config([$setting => $override]);
                }
                $model = $router->modelFor($provider);
                $started = hrtime(true);
                $body = $writer->generateFromFacts($fixture['name'], $facts, $fixture['source'], provider: $provider, pinProvider: true);
                $seconds = round((hrtime(true) - $started) / 1e9, 3);
                $accepted = $body !== null && $writer->listingErrors() === [];
                $results[] = [
                    'provider' => $provider,
                    'model' => $model,
                    'first_pass_accepted' => $accepted && $writer->listingAttempts() === 1,
                    'accepted' => $accepted,
                    'attempts' => $writer->listingAttempts(),
                    'seconds' => $seconds,
                    'seconds_to_usable_copy' => $accepted ? $seconds : null,
                    'validation_errors' => $writer->listingErrors(),
                    'body' => $body,
                ];
            } finally {
                config([$setting => $original]);
            }
        }

        $this->line(json_encode([
            'name' => $fixture['name'],
            'source_sha256' => hash('sha256', $fixture['source']),
            'facts' => $facts,
            'results' => $results,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
