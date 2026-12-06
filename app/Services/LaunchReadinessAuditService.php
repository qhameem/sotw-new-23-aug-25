<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class LaunchReadinessAuditService
{
    private const TITLE_RECOMMENDED_MIN = 30;
    private const TITLE_RECOMMENDED_MAX = 60;
    private const META_DESCRIPTION_RECOMMENDED_MIN = 120;
    private const META_DESCRIPTION_RECOMMENDED_MAX = 160;

    public function pendingReport(): array
    {
        $categories = [];

        foreach ($this->catalog() as $categoryKey => $category) {
            $checks = [];

            foreach ($category['checks'] as $checkKey => $check) {
                $checks[] = [
                    'key' => $checkKey,
                    'label' => $check['label'],
                    'description' => $check['description'],
                    'status' => 'pending',
                    'summary' => 'This check will run when analysis starts.',
                    'fix' => null,
                ];
            }

            $categories[] = [
                'key' => $categoryKey,
                'label' => $category['label'],
                'checks' => $checks,
            ];
        }

        return [
            'launch_score' => 0,
            'seo_score' => 0,
            'ai_score' => 0,
            'trust_score' => 0,
            'passed_checks' => 0,
            'warning_checks' => 0,
            'failed_checks' => 0,
            'status_label' => 'Awaiting scan',
            'summary' => [
                'submitted_url' => null,
                'normalized_url' => null,
                'final_url' => null,
                'scanned_at' => null,
                'page_title' => null,
                'fatal_error' => null,
            ],
            'categories' => $categories,
        ];
    }

    public function run(string $inputUrl, bool $deferRendering = false, ?callable $progress = null): array
    {
        $startedAt = microtime(true);
        $normalizedUrl = $this->normalizeUrl($inputUrl);
        $this->assertSafeHost($normalizedUrl);

        $response = null;
        $fatalError = null;
        $robotsResponse = null;
        $sitemapResponse = null;

        try {
            if ($progress !== null) {
                $progress('loading the website');
            }
            $response = $this->fetch($normalizedUrl);
            $finalUrl = $response->effectiveUri()?->__toString() ?: $normalizedUrl;
            $pageFetchSeconds = microtime(true) - $startedAt;
            $finalHost = parse_url($finalUrl, PHP_URL_HOST);
            $finalPath = parse_url($finalUrl, PHP_URL_PATH) ?: '/';
            $incompleteReason = match (true) {
                $finalHost === 'consent.google.com' || preg_match('~^/(?:consent|captcha|challenge)(?:/|$)~i', $finalPath) => 'The request reached a consent or verification page.',
                ! $response->successful() => 'The page returned HTTP '.$response->status().'.',
                trim($response->body()) === '' => 'The page returned an empty response.',
                ! preg_match('~(?:text/html|application/xhtml\+xml)~i', $response->header('Content-Type') ?: 'text/html') => 'The destination did not return HTML.',
                default => null,
            };
            if ($incompleteReason !== null) {
                return $this->incompleteReport($inputUrl, $normalizedUrl, $finalUrl, $incompleteReason);
            }

            $siteRoot = $this->siteRoot($finalUrl);
        } catch (\Throwable $exception) {
            return $this->incompleteReport($inputUrl, $normalizedUrl, $normalizedUrl, 'The requested page could not be fetched.');
        }

        $finalHost = parse_url($finalUrl, PHP_URL_HOST);
        $headers = array_change_key_case($response->headers(), CASE_LOWER);
        $html = $response?->body() ?? '';
        $domState = $this->parseHtml($html);
        $content = $this->extractContentState(
            $domState['xpath'],
            is_string($finalHost) ? $finalHost : null,
            $finalUrl,
            isset($siteRoot) ? $siteRoot : $this->siteRoot($finalUrl)
        );
        $pageChecks = new LaunchReadinessPageChecks;
        $auditXPath = $domState['xpath'];
        $initialContent = $content;
        $renderedHtml = null;
        $browserMeasurements = [];
        $visibleText = null;
        $needsRendering = $content['script_count'] > 0
            || filled(config('services.launch_readiness.renderer_url'))
            || filled(config('services.launch_readiness.browserless_token'));

        $renderRequest = null;
        if ($needsRendering) {
            if ($deferRendering) {
                $report = $this->incompleteReport($inputUrl, $normalizedUrl, $finalUrl, 'Waiting to render.');
                $report['status_label'] = 'Waiting to render';

                return $report;
            }

            $renderRequest = $this->requestRenderedHtml($finalUrl);
        }

        if ($progress !== null) {
            $progress('checking how search engines find the site');
        }
        $robotsResponse = $this->fetchOptional($siteRoot.'/robots.txt');
        $sitemapResponse = $this->fetchOptional($siteRoot.'/sitemap.xml');
        $llmsResponse = $this->fetchOptional($siteRoot.'/llms.txt', timeout: 4);

        if ($needsRendering) {
            if ($progress !== null) {
                $progress('loading the page in a browser');
            }
            [$renderedHtml, $browserMeasurements, $visibleText] = $this->resolveRenderedPage($renderRequest);

            if ($renderedHtml !== null) {
                $renderedPage = $this->parseHtml($renderedHtml);
                $auditXPath = $renderedPage['xpath'];
                $content = $this->extractContentState($auditXPath, $finalHost, $finalUrl, $siteRoot);
            }
        }

        if ($progress !== null) {
            $progress('checking the site icon');
        }
        $faviconState = $this->faviconState(
            $content['favicon'],
            $finalUrl,
            isset($siteRoot) ? $siteRoot : $this->siteRoot($finalUrl)
        );

        $resultsByKey = [
            'page_status' => $this->pageStatusResult($response, $fatalError),
            'https' => $this->httpsResult($finalUrl),
            'title_tag' => $this->titleResult($content['title']),
            'meta_description' => $this->metaDescriptionResult($content['meta_description']),
            'canonical_url' => $this->canonicalResult($content['canonical'], $finalUrl),
            'favicon' => $this->faviconResult($faviconState),
            'viewport_meta' => $this->viewportResult($content['viewport']),
            'html_lang' => $this->htmlLangResult($content['html_lang']),
        ];

        if ($progress !== null) {
            $progress('checking headings and image descriptions');
        }
        $resultsByKey += [
            'topic_alignment' => $pageChecks->topicAlignment($auditXPath, $content['title'], $finalUrl),
            'h1_tag' => $this->h1Result($content['h1_count']),
            'heading_hierarchy' => $this->headingHierarchyResult($content['h1_count'], $content['heading_levels']),
            'image_alt_text' => $this->imageAltResult($content['images_count'], $content['images_with_alt'], $content['images_with_empty_alt'], $content['decorative_images'], $content['image_evidence']),
        ];

        if ($progress !== null) {
            $progress('checking security and search settings');
        }
        $resultsByKey += [
            'https_redirects' => $this->httpsRedirectResult($normalizedUrl, $finalUrl),
            'indexability' => $this->indexabilityResult(array_merge($initialContent['robots_meta'], $content['robots_meta']), $headers['x-robots-tag'] ?? []),
            'security_headers' => $this->securityHeadersResult($headers),
            'compression' => $this->compressionResult($headers),
            'robots_txt' => $pageChecks->robots($robotsResponse, $finalUrl),
            'sitemap_xml' => $pageChecks->sitemap($sitemapResponse),
            'insecure_destinations' => $pageChecks->insecureDestinations($domState['xpath'], $finalUrl),
            'llms_txt' => $pageChecks->llmsText($llmsResponse),
        ];

        if ($progress !== null) {
            $progress('checking accessibility');
        }
        $resultsByKey += [
            'form_labels' => $this->formLabelsResult($content['labeled_inputs'], $content['inputs_count']),
            'landmarks' => $this->landmarksResult($content['landmarks']),
        ];

        if ($progress !== null) {
            $progress('checking social media previews');
        }
        $resultsByKey += [
            'open_graph_basics' => $this->openGraphBasicsResult($content['og']),
            'open_graph_image' => $this->openGraphImageResult($content['og']['image'] ?? null),
            'twitter_card' => $this->twitterCardResult($content['twitter_card']),
            'structured_data' => $this->structuredDataResult(
                $content['structured_data_count'],
                $content['invalid_structured_data_count'],
                $pageChecks->schemaEvidence($content['schema_entities'], $visibleText ?? $content['page_text']),
            ),
        ];

        if ($progress !== null) {
            $progress('checking links');
        }
        $resultsByKey += [
            'internal_links' => $this->internalLinksResult($content['internal_links'], $content['link_targets']),
            'external_links' => $this->externalLinksResult($content['external_links']),
            'privacy_contact' => $this->privacyContactResult($content['trust_links']),
        ];

        if ($progress !== null) {
            $progress('reviewing page content');
        }
        $resultsByKey += [
            'primary_cta' => $this->primaryCtaResult($content['cta_texts']),
            'unique_viewpoint' => $this->uniqueViewpointResult($content['page_text']),
            'content_clarity' => $this->contentClarityResult($content['page_text'], $content['headings_count'], $content['paragraph_count']),
            'media_support' => $this->mediaSupportResult($content['images_count'], $content['video_count']),
            'crawlable_content' => $this->crawlableContentResult($initialContent['page_text']),
            'javascript_dependency' => $this->javascriptDependencyResult($content['page_text'], $content['script_count']),
        ];

        $renderedChecks = ['h1_tag', 'heading_hierarchy', 'image_alt_text', 'form_labels', 'landmarks', 'topic_alignment',
            'internal_links', 'external_links', 'privacy_contact', 'primary_cta', 'unique_viewpoint',
            'content_clarity', 'media_support'];

        $partial = $initialContent['script_count'] > 0 && $renderedHtml === null;

        if ($partial) {
            foreach ([...$renderedChecks, 'title_tag', 'meta_description', 'canonical_url', 'viewport_meta',
                'html_lang', 'open_graph_basics', 'open_graph_image', 'twitter_card', 'structured_data',
                'javascript_dependency'] as $key) {
                if ($resultsByKey[$key]['status'] === 'pass'
                    && ! in_array($key, ['form_labels', 'javascript_dependency'], true)) {
                    $resultsByKey[$key]['summary'] .= ' Checked in the initial HTML.';

                    continue;
                }

                $resultsByKey[$key] = [
                    'status' => 'initial_html_only',
                    'summary' => ($key === 'javascript_dependency' ? '' : $resultsByKey[$key]['summary'].' ')
                        .'Browser rendering couldn’t finish. Only the initial HTML was checked.',
                ];
            }
        } elseif ($renderedHtml !== null) {
            foreach ($renderedChecks as $key) {
                if (! isset($resultsByKey[$key])) {
                    continue;
                }

                $resultsByKey[$key]['summary'] .= ' Checked after JavaScript rendered.';
            }

            if ($initialContent['h1_count'] === 0 && $content['h1_count'] > 0) {
                $resultsByKey['h1_tag']['summary'] .= ' No H1 was present in the initial HTML.';
            }

            $dependsOnJavascript = ($initialContent['h1_count'] === 0 && $content['h1_count'] > 0)
                || Str::length($content['page_text']) - Str::length($initialContent['page_text']) >= 250;

            $resultsByKey['javascript_dependency'] = $dependsOnJavascript
                ? $this->warning('JavaScript adds key content that is missing from the initial HTML.')
                : $this->pass('The browser check did not detect substantial content added by JavaScript.');
        }

        $resultsByKey += LaunchReadinessBrowserChecks::results($browserMeasurements);
        $categories = [];
        $passed = 0;
        $warnings = 0;
        $failed = 0;

        foreach ($this->catalog() as $categoryKey => $category) {
            $checks = [];

            foreach ($category['checks'] as $checkKey => $check) {
                $result = $resultsByKey[$checkKey] ?? $this->unknownResult();
                $checks[] = [
                    'key' => $checkKey,
                    'label' => $check['label'],
                    'description' => $check['description'],
                    'status' => $result['status'],
                    'summary' => $result['summary'],
                    'fix' => in_array($result['status'], ['warning', 'fail'], true) ? ($result['fix'] ?? $check['fix'] ?? null) : null,
                    'meta' => $result['meta'] ?? [],
                ];

                if ($result['status'] === 'pass') {
                    $passed++;
                } elseif ($result['status'] === 'warning') {
                    $warnings++;
                } elseif ($result['status'] === 'fail') {
                    $failed++;
                }
            }

            $categories[] = [
                'key' => $categoryKey,
                'label' => $category['label'],
                'checks' => $checks,
            ];
        }

        if ($progress !== null) {
            $progress('calculating your scores');
        }
        [$seoScore, $aiScore, $trustScore, $launchScore] = $this->scoresFromResults($resultsByKey);
        $hasLaunchBlocker = ! empty($resultsByKey['indexability']['meta']['launch_blocker']);
        if ($hasLaunchBlocker) {
            $launchScore = min($launchScore, 54);
        }
        if ($partial) {
            $seoScore = $aiScore = $trustScore = $launchScore = 0;
        }

        $totalTestTimeSeconds = round(max(microtime(true) - $startedAt, 0), 2);

        return [
            'launch_score' => $launchScore,
            'seo_score' => $seoScore,
            'ai_score' => $aiScore,
            'trust_score' => $trustScore,
            'passed_checks' => $passed,
            'warning_checks' => $warnings,
            'failed_checks' => $failed,
            'status_label' => $partial ? 'Partial report' : ($hasLaunchBlocker ? 'Launch blocker detected' : $this->statusLabel($launchScore)),
            'summary' => [
                'submitted_url' => $inputUrl,
                'normalized_url' => $normalizedUrl,
                'final_url' => $finalUrl,
                'final_host' => $finalHost,
                'scanned_at' => now()->toIso8601String(),
                'page_title' => $content['title'],
                'partial' => $partial,
                'page_fetch_seconds' => round($pageFetchSeconds, 2),
                'html_bytes' => strlen($html),
                'fatal_error' => $fatalError,
                'total_test_time_seconds' => $totalTestTimeSeconds,
            ],
            'categories' => $categories,
        ];
    }

    private function incompleteReport(string $submittedUrl, string $normalizedUrl, string $finalUrl, string $reason): array
    {
        $report = $this->pendingReport();
        $report['status_label'] = 'Scan incomplete';
        $report['categories'] = [];
        $report['summary'] = array_replace($report['summary'], [
            'submitted_url' => $submittedUrl,
            'normalized_url' => $normalizedUrl,
            'final_url' => $finalUrl,
            'final_host' => parse_url($finalUrl, PHP_URL_HOST),
            'scanned_at' => now()->toIso8601String(),
            'incomplete_reason' => $reason,
        ]);

        return $report;
    }

    public function normalizeUrl(string $inputUrl): string
    {
        $candidate = trim($inputUrl);

        if (! str_contains($candidate, '://')) {
            $candidate = 'https://'.$candidate;
        }

        if (! filter_var($candidate, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('Please enter a valid public URL.');
        }

        $scheme = parse_url($candidate, PHP_URL_SCHEME);

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Only http and https URLs are supported.');
        }

        return $candidate;
    }

    private function assertSafeHost(string $url): void
    {
        $host = rtrim(trim(Str::lower((string) parse_url($url, PHP_URL_HOST)), '[]'), '.');

        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.test')) {
            throw new RuntimeException('Please enter a publicly accessible URL.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                throw new RuntimeException('Private or reserved IP addresses are not allowed.');
            }

            return;
        }

        $resolvedIps = gethostbynamel($host) ?: [];

        foreach ($resolvedIps as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                throw new RuntimeException('Private or reserved destinations are not allowed.');
            }
        }
    }

    private function fetch(string $url): Response
    {
        return Http::accept('text/html,application/xhtml+xml')
            ->withHeaders(['Accept-Encoding' => 'gzip, deflate'])
            ->timeout(12)
            ->connectTimeout(6)
            ->withOptions([
                'allow_redirects' => [
                    'max' => 5,
                    'track_redirects' => true,
                    'on_redirect' => fn ($request, $response, $uri) => $this->assertSafeHost((string) $uri),
                ],
                'http_errors' => false,
            ])
            ->get($url);
    }

    private function fetchOptional(string $url, int $timeout = 8): ?Response
    {
        try {
            return Http::timeout($timeout)
                ->connectTimeout(min(4, $timeout))
                ->withOptions([
                    'allow_redirects' => [
                        'max' => 3,
                        'track_redirects' => true,
                        'on_redirect' => fn ($request, $response, $uri) => $this->assertSafeHost((string) $uri),
                    ],
                    'http_errors' => false,
                ])
                ->get($url);
        } catch (ConnectionException | RuntimeException) {
            return null;
        }
    }

    private function siteRoot(string $url): string
    {
        $parts = parse_url($url);

        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$scheme}://{$host}{$port}";
    }

    private function parseHtml(string $html): array
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($html !== '' ? $html : '<html><head></head><body></body></html>');
        libxml_clear_errors();

        return [
            'dom' => $dom,
            'xpath' => new DOMXPath($dom),
        ];
    }

    private function extractContentState(DOMXPath $xpath, ?string $host = null, ?string $finalUrl = null, ?string $siteRoot = null): array
    {
        $title = trim((string) $xpath->evaluate('string((/html/head/title)[1])'));
        $metaDescription = trim((string) $xpath->evaluate('string((//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]/@content)[1])'));
        $canonical = trim((string) $xpath->evaluate('string((//link[translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="canonical"]/@href)[1])'));
        $favicon = trim((string) $xpath->evaluate('string((//link[contains(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"icon")]/@href)[1])'));
        $viewport = trim((string) $xpath->evaluate('string((//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="viewport"]/@content)[1])'));
        $htmlLang = trim((string) $xpath->evaluate('string(/html/@lang)'));
        $robotsMeta = [];
        foreach ($xpath->query('//meta[@name and @content]') as $node) {
            if (in_array(Str::lower(trim($node->getAttribute('name'))), ['robots', 'googlebot', 'bingbot'], true)) {
                $robotsMeta[] = $node->getAttribute('content');
            }
        }

        $og = [
            'title' => trim((string) $xpath->evaluate('string((//meta[@property="og:title"]/@content)[1])')),
            'description' => trim((string) $xpath->evaluate('string((//meta[@property="og:description"]/@content)[1])')),
            'type' => trim((string) $xpath->evaluate('string((//meta[@property="og:type"]/@content)[1])')),
            'image' => trim((string) $xpath->evaluate('string((//meta[@property="og:image"]/@content)[1])')),
        ];

        if ($og['image'] !== '' && $finalUrl && $siteRoot) {
            $og['image'] = $this->resolveAssetUrl($og['image'], $finalUrl, $siteRoot) ?? $og['image'];
        }

        $twitterCard = trim((string) $xpath->evaluate('string((//meta[@name="twitter:card"]/@content)[1])'));
        $structuredDataCount = 0;
        $invalidStructuredDataCount = 0;
        $schemaEntities = [];
        foreach ($xpath->query('//script[@type="application/ld+json"]') as $node) {
            $structuredDataCount++;
            $decoded = json_decode($node->textContent);
            if (! is_object($decoded) && (! is_array($decoded) || $decoded === [] || count(array_filter($decoded, 'is_object')) !== count($decoded))) {
                $invalidStructuredDataCount++;

                continue;
            }
            $queue = is_object($decoded) ? [$decoded] : $decoded;
            for ($i = 0; $i < min(count($queue), 100); $i++) {
                $entity = (array) $queue[$i];
                if (count($schemaEntities) >= 100) {
                    break;
                }
                $schemaEntities[] = $entity;
                foreach (['@graph', 'mainEntity'] as $key) {
                    $nested = $entity[$key] ?? [];
                    array_push($queue, ...array_slice(is_object($nested) ? [$nested] : (is_array($nested) ? $nested : []), 0, 100));
                }
            }
        }
        $h1Count = (int) $xpath->evaluate('count(//h1)');
        $headingLevels = [];
        foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6') as $heading) {
            $headingLevels[] = (int) substr($heading->nodeName, 1);
        }
        $headingsCount = (int) $xpath->evaluate('count(//h1|//h2|//h3)');
        $paragraphCount = (int) $xpath->evaluate('count(//p[string-length(normalize-space(.)) > 0])');
        $scriptCount = (int) $xpath->evaluate('count(//script[not(@type) or @type="module" or @type="text/javascript" or @type="application/javascript"])');
        $videoCount = (int) $xpath->evaluate('count(//video|//iframe[contains(@src, "youtube") or contains(@src, "vimeo")])');
        $landmarks = [
            'header' => (int) $xpath->evaluate('count(//header)'),
            'main' => (int) $xpath->evaluate('count(//main)'),
            'nav' => (int) $xpath->evaluate('count(//nav)'),
            'footer' => (int) $xpath->evaluate('count(//footer)'),
        ];

        $imagesCount = 0;
        $imagesWithAlt = 0;
        $imagesWithEmptyAlt = 0;
        $decorativeImages = 0;
        $imageEvidence = [];
        $linkTargets = [];
        $inputsCount = 0;
        $labeledInputs = 0;
        $internalLinks = 0;
        $externalLinks = 0;
        $trustLinks = [];
        $ctaTexts = [];

        $nodes = $xpath->query('//img');

        foreach ($nodes ?: [] as $node) {
            $imagesCount++;
            $alt = $node->attributes?->getNamedItem('alt');
            $empty = $alt !== null && trim($alt->nodeValue) === '';
            $decorative = $empty && (
                in_array(strtolower($node->getAttribute('role')), ['none', 'presentation'], true)
                || $node->getAttribute('aria-hidden') === 'true'
                || (bool) $xpath->evaluate('boolean(ancestor::a[@aria-label or @aria-labelledby or normalize-space(.) != ""])', $node)
            );
            $decorativeImages += (int) $decorative;
            if ($alt === null || ($empty && ! $decorative)) {
                $imageEvidence[] = ($alt === null ? 'Missing alt attribute' : 'Empty alt text')
                    .' · '.Str::limit($node->getAttribute('src') ?: 'Image without src', 240);
            }
            if ($alt !== null) {
                $imagesWithAlt++;
                $imagesWithEmptyAlt += (int) $empty;
            }
        }

        $host = Str::lower((string) $host);

        $elementsById = [];
        foreach ($xpath->query('//*[@id]') as $element) {
            $elementsById[$element->getAttribute('id')] ??= $element;
        }

        $labelsByTarget = [];
        foreach ($xpath->query('//label[@for]') as $label) {
            if (trim($label->textContent) !== '') {
                $labelsByTarget[$label->getAttribute('for')] = true;
            }
        }

        foreach ($xpath->query('//input|//textarea|//select') as $node) {
            $type = $node->nodeName === 'input' ? Str::lower(trim($node->getAttribute('type'))) : '';
            if (in_array($type, ['hidden', 'submit', 'reset', 'button', 'image'], true)
                || $xpath->evaluate('boolean(ancestor-or-self::*[@hidden] | ancestor::template)', $node)) {
                continue;
            }

            $inputsCount++;
            $id = $node->getAttribute('id');
            $wrappingLabel = $xpath->query('ancestor::label[1]', $node)->item(0);
            $hasWrappingLabel = $wrappingLabel && trim($wrappingLabel->textContent) !== ''
                && (! $wrappingLabel->hasAttribute('for') || ($id !== '' && $wrappingLabel->getAttribute('for') === $id));
            $hasLabelledBy = false;
            foreach (preg_split('/\s+/', trim($node->getAttribute('aria-labelledby')), -1, PREG_SPLIT_NO_EMPTY) as $labelId) {
                $reference = $elementsById[$labelId] ?? null;
                if ($reference && trim($reference->getAttribute('aria-label').' '.$reference->textContent) !== '') {
                    $hasLabelledBy = true;
                    break;
                }
            }

            if ($hasLabelledBy || $hasWrappingLabel || ($id !== '' && isset($labelsByTarget[$id]))
                || trim($node->getAttribute('aria-label')) !== '' || trim($node->getAttribute('title')) !== '') {
                $labeledInputs++;
            }
        }

        foreach ($xpath->query('//a[@href]') ?: [] as $node) {
            $href = trim((string) $node->attributes?->getNamedItem('href')?->nodeValue);
            $text = Str::lower(trim(preg_replace('/\s+/', ' ', $node->textContent ?? '')));

            if ($href === '') {
                continue;
            }

            if (Str::startsWith($href, ['mailto:', 'tel:'])) {
                $trustLinks[] = $href;

                continue;
            }

            if (Str::startsWith($href, '#')) {
                continue;
            }

            if (count($linkTargets) < 5) {
                try {
                    $base = new Uri($finalUrl);
                    $target = UriResolver::resolve($base, new Uri($href))->withFragment('');
                    if ($target->getScheme() === $base->getScheme() && $target->getAuthority() === $base->getAuthority()
                        && $target->getUserInfo() === '' && (string) $target !== $finalUrl) {
                        $linkTargets[(string) $target] = true;
                    }
                } catch (\InvalidArgumentException) {
                    // Ignore malformed link destinations.
                }
            }

            if (Str::startsWith($href, '/')) {
                $internalLinks++;
            } else {
                $hrefHost = Str::lower((string) parse_url($href, PHP_URL_HOST));
                if ($host !== '' && $hrefHost === $host) {
                    $internalLinks++;
                } elseif ($hrefHost !== '') {
                    $externalLinks++;
                }
            }

            if (preg_match('/privacy|contact|about|terms|security|support/', $href.' '.$text)) {
                $trustLinks[] = $href.' '.$text;
            }

            if (preg_match('/start|try|book|sign up|signup|get started|launch|submit|buy|download|contact sales|request demo/', $text)) {
                $ctaTexts[] = $text;
            }
        }

        $textNodes = $xpath->query('//body//text()[not(ancestor::script or ancestor::style or ancestor::template or ancestor::noscript or ancestor::*[@hidden])]');
        $text = [];
        foreach ($textNodes as $node) {
            $text[] = $node->nodeValue;
        }
        $pageText = trim(preg_replace('/\s+/', ' ', implode(' ', $text)));

        return [
            'title' => $title,
            'meta_description' => $metaDescription,
            'canonical' => $canonical,
            'favicon' => $favicon,
            'viewport' => $viewport,
            'html_lang' => $htmlLang,
            'robots_meta' => $robotsMeta,
            'og' => $og,
            'twitter_card' => $twitterCard,
            'structured_data_count' => $structuredDataCount,
            'schema_entities' => $schemaEntities,
            'h1_count' => $h1Count,
            'heading_levels' => $headingLevels,
            'invalid_structured_data_count' => $invalidStructuredDataCount,
            'headings_count' => $headingsCount,
            'paragraph_count' => $paragraphCount,
            'script_count' => $scriptCount,
            'video_count' => $videoCount,
            'inputs_count' => $inputsCount,
            'labeled_inputs' => $labeledInputs,
            'landmarks' => $landmarks,
            'images_count' => $imagesCount,
            'images_with_alt' => $imagesWithAlt,
            'images_with_empty_alt' => $imagesWithEmptyAlt,
            'decorative_images' => $decorativeImages,
            'image_evidence' => array_slice(array_merge(
                array_filter($imageEvidence, fn ($item) => Str::startsWith($item, 'Missing')),
                array_filter($imageEvidence, fn ($item) => Str::startsWith($item, 'Empty')),
            ), 0, 8),
            'link_targets' => array_keys($linkTargets),
            'internal_links' => $internalLinks,
            'external_links' => $externalLinks,
            'trust_links' => $trustLinks,
            'cta_texts' => array_values(array_unique($ctaTexts)),
            'page_text' => $pageText,
        ];
    }

    private function pageStatusResult(?Response $response, ?string $fatalError): array
    {
        if ($fatalError) {
            return $this->fail("We couldn't load the page: {$fatalError}");
        }

        if (! $response) {
            return $this->fail("We couldn't load the page.");
        }

        if ($response->successful()) {
            return $this->pass('The submitted page loaded successfully.');
        }

        if ($response->redirect()) {
            return $this->warning('The URL redirects before landing on the final page.');
        }

        return $this->fail('The page did not return a successful response.');
    }

    private function httpsResult(string $finalUrl): array
    {
        return Str::startsWith($finalUrl, 'https://')
            ? $this->pass('The final page is served over HTTPS.')
            : $this->fail('The final page is not using HTTPS.');
    }

    private function titleResult(string $title): array
    {
        $length = Str::length($title);

        if ($length === 0) {
            return $this->fail('No HTML title tag was found.');
        }

        if ($length < self::TITLE_RECOMMENDED_MIN || $length > self::TITLE_RECOMMENDED_MAX) {
            return $this->warning("A title exists, but the length ({$length} chars) is outside the recommended " . self::TITLE_RECOMMENDED_MIN . '-' . self::TITLE_RECOMMENDED_MAX . ' character range.');
        }

        return $this->pass('The page has a clear title tag.');
    }

    private function metaDescriptionResult(string $description): array
    {
        $length = Str::length($description);

        if ($length === 0) {
            return $this->fail('No meta description was found.');
        }

        if ($length < self::META_DESCRIPTION_RECOMMENDED_MIN || $length > self::META_DESCRIPTION_RECOMMENDED_MAX) {
            return $this->warning("A meta description exists, but the length ({$length} chars) is outside the recommended " . self::META_DESCRIPTION_RECOMMENDED_MIN . '-' . self::META_DESCRIPTION_RECOMMENDED_MAX . ' character range.');
        }

        return $this->pass('The page has a usable meta description.');
    }

    private function canonicalResult(string $canonical, string $finalUrl): array
    {
        if ($canonical === '') {
            return $this->warning('No canonical URL was found.');
        }

        $canonicalHost = parse_url($canonical, PHP_URL_HOST);
        $finalHost = parse_url($finalUrl, PHP_URL_HOST);

        if ($canonicalHost && $finalHost && ! hash_equals(Str::lower($canonicalHost), Str::lower($finalHost))) {
            return $this->warning('A canonical URL exists, but it points to a different host.');
        }

        return $this->pass('A canonical URL is present.');
    }

    private function faviconResult(array $faviconState): array
    {
        $label = $faviconState['label'] ?? 'favicon.ico';
        $httpCode = $faviconState['http_code'];
        $previewUrl = $faviconState['preview_url'] ?? null;

        if ($faviconState['is_reachable']) {
            return $this->pass(
                "Favicon found and reachable: {$label} (HTTP {$httpCode}).",
                [
                    'preview_url' => $previewUrl,
                ]
            );
        }

        if ($faviconState['is_declared']) {
            $statusText = $httpCode ? "HTTP {$httpCode}" : 'unreachable';

            return $this->warning(
                "Favicon found but not reachable: {$label} ({$statusText}).",
                [
                    'preview_url' => $previewUrl,
                ]
            );
        }

        if ($httpCode) {
            return $this->warning("No favicon found or reachable: {$label} (HTTP {$httpCode}).");
        }

        return $this->warning('No favicon found or reachable.');
    }

    private function viewportResult(string $viewport): array
    {
        return $viewport !== ''
            ? $this->pass('A viewport meta tag is present.')
            : $this->warning('No viewport meta tag was detected.');
    }

    private function htmlLangResult(string $htmlLang): array
    {
        return $htmlLang !== ''
            ? $this->pass('The HTML lang attribute is set.')
            : $this->warning('The HTML lang attribute is missing.');
    }

    private function h1Result(int $count): array
    {
        if ($count === 0) {
            return $this->fail('No H1 heading was found in the HTML checked.');
        }

        if ($count > 1) {
            return $this->warning("The page has {$count} H1 headings.");
        }

        return $this->pass('The page has a single H1 heading.');
    }

    private function headingHierarchyResult(int $h1Count, array $levels): array
    {
        if ($h1Count === 0) {
            return $this->fail('Heading hierarchy is weak because the page is missing an H1.');
        }

        $previous = 0;
        foreach ($levels as $level) {
            if ($previous === 0 && $level !== 1) {
                return $this->warning("The first heading is H{$level}.");
            }
            if ($level > $previous + 1) {
                return $this->warning("The heading order skips from H{$previous} to H{$level}.");
            }
            $previous = $level;
        }

        return $this->pass('The heading order does not skip levels.');
    }

    private function imageAltResult(int $imagesCount, int $imagesWithAlt, int $imagesWithEmptyAlt, int $decorativeImages, array $evidence): array
    {
        if ($imagesCount === 0) {
            return $this->pass('No images require an alt text check.');
        }

        $missing = $imagesCount - $imagesWithAlt;
        $finding = "{$missing} of {$imagesCount} images have no alt attribute.";
        $finding .= " {$imagesWithEmptyAlt} have empty alt text.";
        if ($decorativeImages > 0) {
            $finding .= " {$decorativeImages} appear decorative or already have adjacent link text.";
        }
        if ($imagesWithEmptyAlt > $decorativeImages) {
            $finding .= ' Review the remaining empty alternatives in context.';
        }

        if ($missing === 0) {
            return $this->pass($finding, ['evidence' => $evidence, 'empty_alt_to_review' => $imagesWithEmptyAlt - $decorativeImages]);
        }

        if ($imagesWithAlt > 0) {
            return $this->warning($finding, ['evidence' => $evidence]);
        }

        return $this->fail($finding, ['evidence' => $evidence]);
    }

    private function httpsRedirectResult(string $normalizedUrl, string $finalUrl): array
    {
        if (Str::startsWith($normalizedUrl, 'https://') && Str::startsWith($finalUrl, 'https://')) {
            return $this->pass('The submitted HTTPS URL ends on HTTPS. No HTTP redirect was tested.');
        }

        if (Str::startsWith($finalUrl, 'https://')) {
            return $this->pass('The submitted HTTP URL redirected to HTTPS.');
        }

        return $this->fail('The page does not end on an HTTPS destination.');
    }

    private function indexabilityResult(array $robotsMeta, array $headerValues): array
    {
        $directives = [];
        foreach ($robotsMeta as $value) {
            $directives = [...$directives, ...preg_split('/[\s,]+/', Str::lower(trim($value)))];
        }

        foreach ($headerValues as $header) {
            $applies = true;
            foreach (explode(',', Str::lower($header)) as $value) {
                $value = trim($value);
                if (preg_match('/^([a-z0-9_*+-]+):\s*(.*)$/', $value, $match)) {
                    if (in_array($match[1], ['max-snippet', 'max-image-preview', 'max-video-preview', 'unavailable_after'], true)) {
                        continue;
                    }
                    $applies = in_array($match[1], ['robots', 'googlebot', 'bingbot', '*'], true);
                    $value = $match[2];
                }
                if ($applies) {
                    $directives = [...$directives, ...preg_split('/\s+/', $value)];
                }
            }
        }

        if (array_intersect(['noindex', 'none'], $directives)) {
            return $this->fail('The page sends a noindex or none directive for search crawlers.', ['launch_blocker' => true]);
        }

        return $this->pass('No noindex directive was found for the search crawlers checked.');
    }

    private function securityHeadersResult(array $headers): array
    {
        $first = fn (string $name): string => trim(implode(', ', $headers[$name] ?? []));
        $csp = $first('content-security-policy');
        $hsts = $first('strict-transport-security');
        $frameOptions = $first('x-frame-options');
        $referrer = $first('referrer-policy');
        preg_match('/(?:^|;)\s*script-src\s+([^;,]+)/i', $csp, $scriptPolicy);
        preg_match('/(?:^|;)\s*default-src\s+([^;,]+)/i', $csp, $defaultPolicy);
        $sources = preg_split('/\s+/', strtolower(trim($scriptPolicy[1] ?? $defaultPolicy[1] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        $hasResourcePolicy = $sources !== [] && ! in_array('*', $sources, true)
            && ! (in_array("'unsafe-inline'", $sources, true) && in_array("'unsafe-eval'", $sources, true));
        $controls = [
            'Strict-Transport-Security' => [$hsts !== '', preg_match('/(?:^|;)\s*max-age\s*=\s*[1-9][0-9]*/i', $hsts)],
            'Content-Security-Policy' => [$csp !== '', $hasResourcePolicy],
            'X-Content-Type-Options' => [$first('x-content-type-options') !== '', strcasecmp($first('x-content-type-options'), 'nosniff') === 0],
            'Frame protection' => [$frameOptions !== '' || stripos($csp, 'frame-ancestors') !== false,
                in_array(strtoupper($frameOptions), ['DENY', 'SAMEORIGIN'], true) || preg_match('/(?:^|;)\s*frame-ancestors\s+(?!\*)[^;]+/i', $csp)],
            'Referrer-Policy' => [$referrer !== '', (bool) array_intersect(
                array_map('trim', explode(',', strtolower($referrer))),
                ['no-referrer', 'same-origin', 'strict-origin', 'strict-origin-when-cross-origin'],
            )],
        ];
        $fixes = [
            'Strict-Transport-Security' => 'Set a positive max-age on HTTPS responses.',
            'Content-Security-Policy' => 'Review default-src or script-src and restrict the sources the page can load.',
            'X-Content-Type-Options' => 'Set nosniff.',
            'Frame protection' => 'Set a restricted frame-ancestors policy or use DENY or SAMEORIGIN.',
            'Referrer-Policy' => 'Set a policy such as strict-origin-when-cross-origin.',
        ];
        $evidence = [];
        foreach ($controls as $name => [$present, $usable]) {
            $evidence[] = $usable ? 'Detected · '.$name : ($present ? 'Weak or narrow' : 'Missing').' · '.$name.'. '.$fixes[$name];
        }
        $usable = count(array_filter($controls, fn ($control) => $control[1]));
        $summary = "{$usable} of 5 baseline browser protections detected with usable values.";

        return $usable === 5 ? $this->pass($summary, ['evidence' => $evidence]) : $this->warning($summary, ['evidence' => $evidence]);
    }

    private function compressionResult(array $headers): array
    {
        $values = $headers['content-encoding'] ?? $headers['x-encoded-content-encoding'] ?? [];
        $encoding = preg_split('/[\s,]+/', Str::lower(implode(',', $values)));

        return array_intersect(['br', 'gzip', 'deflate', 'zstd'], $encoding)
            ? $this->pass('Response compression is enabled.')
            : $this->warning('The page response used no recognized compression after gzip and deflate were requested.');
    }

    private function formLabelsResult(int $labeledInputs, int $inputsCount): array
    {
        if ($inputsCount === 0) {
            return $this->pass('No form fields were found that need label coverage.');
        }

        if ($labeledInputs === $inputsCount) {
            return $this->pass('The form fields checked appear to have labels.');
        }

        if ($labeledInputs > 0) {
            return $this->warning('Some form controls appear to be missing labels.');
        }

        return $this->fail('Form controls appear to be missing labels.');
    }

    private function landmarksResult(array $landmarks): array
    {
        $count = collect($landmarks)->filter(fn (int $value) => $value > 0)->count();

        return $count >= 3
            ? $this->pass('The page uses several semantic landmarks.')
            : $this->warning('The page uses limited semantic landmarks.');
    }

    private function openGraphBasicsResult(array $og): array
    {
        $missing = [];
        foreach (['title', 'description', 'type'] as $field) {
            if (blank($og[$field] ?? null)) {
                $missing[] = "og:{$field}";
            }
        }

        if ($missing !== []) {
            return $this->warning('Missing or empty tags: '.implode(', ', $missing).'.');
        }

        $lengthWarnings = [];
        $ogTitleLength = Str::length((string) ($og['title'] ?? ''));
        $ogDescriptionLength = Str::length((string) ($og['description'] ?? ''));

        if ($ogTitleLength > 0 && ($ogTitleLength < self::TITLE_RECOMMENDED_MIN || $ogTitleLength > self::TITLE_RECOMMENDED_MAX)) {
            $lengthWarnings[] = "og:title ({$ogTitleLength} chars, recommended " . self::TITLE_RECOMMENDED_MIN . '-' . self::TITLE_RECOMMENDED_MAX . ')';
        }

        if ($ogDescriptionLength > 0 && ($ogDescriptionLength < self::META_DESCRIPTION_RECOMMENDED_MIN || $ogDescriptionLength > self::META_DESCRIPTION_RECOMMENDED_MAX)) {
            $lengthWarnings[] = "og:description ({$ogDescriptionLength} chars, recommended " . self::META_DESCRIPTION_RECOMMENDED_MIN . '-' . self::META_DESCRIPTION_RECOMMENDED_MAX . ')';
        }

        if ($lengthWarnings !== []) {
            return $this->warning('Core Open Graph fields are present, but recommended lengths could be improved for ' . implode(' and ', $lengthWarnings) . '.');
        }

        return $this->pass('Core Open Graph fields are present.');
    }

    private function openGraphImageResult(?string $image): array
    {
        if (blank($image)) {
            return $this->warning('Missing or empty tag: og:image.');
        }

        $response = $this->probePublicAsset($image);
        if ($response === null) {
            return $this->warning('Unable to verify the Open Graph image.');
        }

        $status = $response->status();
        $type = $response->header('Content-Type');
        if ($response->successful() && Str::startsWith(Str::lower($type), 'image/')) {
            return $this->pass("og:image returned HTTP {$status} with an image content type.", ['preview_url' => $image]);
        }

        return $this->warning("Unable to verify og:image as an image. HTTP {$status} · ".($type ?: 'no content type').'.');
    }

    private function twitterCardResult(string $twitterCard): array
    {
        return $twitterCard !== ''
            ? $this->pass('A Twitter card tag is present.')
            : $this->warning('Missing or empty tag: twitter:card.');
    }

    private function structuredDataResult(int $count, int $invalid, array $evidence): array
    {
        if ($invalid > 0) {
            return $this->warning("{$invalid} of {$count} JSON-LD blocks contain invalid JSON or lack a JSON-LD object.");
        }

        if ($evidence !== []) {
            return $this->warning('JSON-LD parsed, but some structured names need a visible-content review.', ['evidence' => $evidence]);
        }

        return $count > 0
            ? $this->pass("{$count} JSON-LD blocks parsed. Rich-result eligibility requires separate validation.")
            : $this->warning('No JSON-LD structured data was detected.');
    }

    private function probePublicAsset(string $url): ?Response
    {
        if (! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return null;
        }

        try {
            $this->assertSafeHost($url);

            return Http::timeout(2)->connectTimeout(1)->withoutRedirecting()->head($url);
        } catch (RuntimeException|ConnectionException) {
            return null;
        }
    }

    private function internalLinksResult(int $count, array $targets): array
    {
        $broken = [];
        $unverified = [];
        foreach ($targets as $url) {
            $response = $this->probePublicAsset($url);
            $status = $response?->status();
            if (in_array($status, [404, 410], true)) {
                $broken[] = "HTTP {$status} · ".$url;
            } elseif (! $response?->successful()) {
                $unverified[] = ($status ? "Unable to verify (HTTP {$status})" : 'Unable to verify (no response)').' · '.$url;
            }
        }

        $summary = "Detected {$count} internal links. Probed ".count($targets).' unique same-origin destinations.';
        $summary .= ' '.count($broken).' returned HTTP 404 or 410. '.count($unverified).' could not be verified.';
        $meta = ['evidence' => array_merge($broken, $unverified)];
        if ($broken !== [] || $unverified !== [] || $count < 3) {
            return $this->warning($summary, $meta);
        }

        return $this->pass($summary);
    }

    private function externalLinksResult(int $count): array
    {
        return $count >= 1
            ? $this->pass('The page links out to at least one external destination.')
            : $this->warning('No external links were detected.');
    }

    private function privacyContactResult(array $trustLinks): array
    {
        return count($trustLinks) >= 1
            ? $this->pass('The page shows at least one trust or contact path.')
            : $this->warning('No obvious privacy, contact, or trust links were detected.');
    }

    private function primaryCtaResult(array $ctaTexts): array
    {
        return count($ctaTexts) >= 1
            ? $this->pass('A likely primary CTA was detected.')
            : $this->warning('No clear call to action was detected.');
    }

    private function uniqueViewpointResult(string $pageText): array
    {
        $signals = [
            '/why we built/i',
            '/our experience/i',
            '/case study/i',
            '/lessons learned/i',
            '/behind the scenes/i',
            '/customers?/i',
            '/results?/i',
            '/founded by/i',
            '/we spent/i',
        ];

        $matches = collect($signals)->filter(fn (string $pattern) => preg_match($pattern, $pageText) === 1)->count();

        if ($matches >= 2) {
            return $this->pass('The page shows signs of a specific point of view.');
        }

        if ($matches === 1) {
            return $this->warning('The page hints at a unique viewpoint, but it could be clearer.');
        }

        return $this->warning('No first-hand perspective phrases matched the automated check.');
    }

    private function contentClarityResult(string $pageText, int $headingsCount, int $paragraphCount): array
    {
        $length = Str::length($pageText);

        if ($length >= 500 && $headingsCount >= 3 && $paragraphCount >= 2) {
            return $this->pass('The page meets the text, heading, and paragraph thresholds.');
        }

        if ($length >= 250 && ($headingsCount >= 2 || $paragraphCount >= 1)) {
            return $this->warning('The page meets some text and structure thresholds.');
        }

        return $this->fail('The page falls below the text and structure thresholds.');
    }

    private function mediaSupportResult(int $imagesCount, int $videoCount): array
    {
        if (($imagesCount + $videoCount) >= 2) {
            return $this->pass('The page includes supporting media.');
        }

        if (($imagesCount + $videoCount) === 1) {
            return $this->warning('The page includes limited supporting media.');
        }

        return $this->warning('No meaningful supporting media was detected.');
    }

    private function crawlableContentResult(string $pageText): array
    {
        $length = Str::length($pageText);

        if ($length >= 500) {
            return $this->pass('A healthy amount of crawlable text content is present in the HTML.');
        }

        if ($length >= 250) {
            return $this->warning('Some crawlable content is present, but it is lighter than ideal.');
        }

        return $this->fail('Very little crawlable text content was found in the HTML response.');
    }

    private function requestRenderedHtml(string $url): ?PromiseInterface
    {
        $endpoint = config('services.launch_readiness.renderer_url');
        $token = config('services.launch_readiness.browserless_token');
        $payload = ['url' => $url];
        $query = [];
        $timeout = 12;

        if (blank($endpoint) && filled($token)) {
            $code = file_get_contents(base_path('scripts/launch-readiness/browser-audit.mjs'));
            $axePath = base_path('node_modules/axe-core/axe.min.js');
            $endpoint = 'https://production-sfo.browserless.io/function';
            $query = ['token' => $token, 'timeout' => 15000];
            $payload = [
                'code' => $code,
                'context' => [
                    'url' => $url,
                    'axeSource' => is_readable($axePath) ? file_get_contents($axePath) : null,
                ],
            ];
            $timeout = 18;
        }

        if (! is_string($endpoint) || ! str_starts_with($endpoint, 'https://')) {
            return null;
        }

        return Http::withOptions(['allow_redirects' => false])
            ->connectTimeout(3)
            ->timeout($timeout)
            ->withQueryParameters($query)
            ->async()
            ->post($endpoint, $payload);
    }

    private function resolveRenderedPage(?PromiseInterface $request): array
    {
        if ($request === null) {
            return [null, [], null];
        }

        try {
            $response = $request->wait();
        } catch (ConnectionException) {
            return [null, [], null];
        }

        if (! $response instanceof Response || ! $response->successful() || strlen($response->body()) > 2_200_000) {
            return [null, [], null];
        }

        $type = strtolower($response->header('Content-Type') ?? '');
        $data = str_contains($type, 'application/json') ? $response->json() : null;
        $html = str_contains($type, 'text/html') ? $response->body() : ($data['html'] ?? null);
        $measurements = $data['measurements'] ?? [];
        $visibleText = $data['visibleText'] ?? null;
        $validHtml = is_string($html) && strlen($html) <= 2_000_000 && preg_match('/<body\b/i', $html);

        return [$validHtml ? $html : null, is_array($measurements) ? $measurements : [], is_string($visibleText) ? Str::substr($visibleText, 0, 60000) : null];
    }

    private function javascriptDependencyResult(string $pageText, int $scriptCount): array
    {
        $length = Str::length($pageText);

        if ($scriptCount > 0 && $length < 250) {
            return $this->fail('The page appears heavily dependent on JavaScript for visible content.');
        }

        if ($scriptCount > 0 && $length < 500) {
            return $this->warning('The page may rely heavily on JavaScript for key content.');
        }

        return $this->pass('The initial HTML did not show signs of heavy JavaScript dependence.');
    }

    private function faviconState(string $favicon, string $finalUrl, string $siteRoot): array
    {
        $rawCandidate = $favicon !== '' ? $favicon : '/favicon.ico';
        $resolvedUrl = $this->resolveAssetUrl($rawCandidate, $finalUrl, $siteRoot);
        $label = $this->assetLabel($rawCandidate, $resolvedUrl);

        if ($resolvedUrl === null) {
            return [
                'is_declared' => $favicon !== '',
                'is_reachable' => false,
                'http_code' => null,
                'label' => $label,
                'preview_url' => null,
            ];
        }

        if (Str::startsWith($resolvedUrl, 'data:')) {
            return [
                'is_declared' => true,
                'is_reachable' => true,
                'http_code' => 200,
                'label' => $label,
                'preview_url' => $resolvedUrl,
            ];
        }

        try {
            $this->assertSafeHost($resolvedUrl);
            $response = $this->fetchOptional($resolvedUrl);
        } catch (\Throwable) {
            $response = null;
        }

        return [
            'is_declared' => $favicon !== '',
            'is_reachable' => (bool) $response?->successful(),
            'http_code' => $response?->status(),
            'label' => $label,
            'preview_url' => $response?->successful() ? $resolvedUrl : null,
        ];
    }

    private function resolveAssetUrl(string $asset, string $finalUrl, string $siteRoot): ?string
    {
        if ($asset === '') {
            return null;
        }

        if (Str::startsWith($asset, 'data:')) {
            return $asset;
        }

        if (Str::startsWith($asset, ['http://', 'https://'])) {
            return $asset;
        }

        $parts = parse_url($finalUrl);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        if (Str::startsWith($asset, '//')) {
            return "{$scheme}:{$asset}";
        }

        if (Str::startsWith($asset, '/')) {
            return "{$scheme}://{$host}{$port}{$asset}";
        }

        $path = $parts['path'] ?? '/';
        $directory = str_contains($path, '/') ? preg_replace('~/[^/]*$~', '/', $path) : '/';

        return "{$scheme}://{$host}{$port}{$directory}{$asset}";
    }

    private function assetLabel(string $rawCandidate, ?string $resolvedUrl): string
    {
        if (Str::startsWith($rawCandidate, 'data:')) {
            return 'inline data URL';
        }

        $path = parse_url($resolvedUrl ?: $rawCandidate, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return $rawCandidate !== '' ? $rawCandidate : 'favicon.ico';
        }

        $basename = basename($path);

        return $basename !== '' ? $basename : ltrim($path, '/');
    }

    private function unknownResult(): array
    {
        return $this->warning('This check was not evaluated.');
    }

    private function pass(string $summary, array $meta = []): array
    {
        return ['status' => 'pass', 'summary' => $summary, 'meta' => $meta];
    }

    private function warning(string $summary, array $meta = []): array
    {
        return ['status' => 'warning', 'summary' => $summary, 'meta' => $meta];
    }

    private function fail(string $summary, array $meta = []): array
    {
        return ['status' => 'fail', 'summary' => $summary, 'meta' => $meta];
    }

    private function scoresFromResults(array $resultsByKey): array
    {
        $seoWeights = [
            'page_status' => 5,
            'https' => 4,
            'title_tag' => 4,
            'meta_description' => 4,
            'canonical_url' => 3,
            'viewport_meta' => 2,
            'html_lang' => 2,
            'indexability' => 5,
            'robots_txt' => 3,
            'sitemap_xml' => 3,
            'open_graph_basics' => 3,
            'open_graph_image' => 1,
            'twitter_card' => 1,
        ];

        $aiWeights = [
            'unique_viewpoint' => 8,
            'content_clarity' => 7,
            'media_support' => 4,
            'crawlable_content' => 8,
            'javascript_dependency' => 4,
            'structured_data' => 4,
        ];

        $trustWeights = [
            'privacy_contact' => 8,
            'primary_cta' => 7,
            'security_headers' => 5,
            'compression' => 2,
            'form_labels' => 3,
        ];

        $seoScore = $this->weightedScore($seoWeights, $resultsByKey);
        $aiScore = $this->weightedScore($aiWeights, $resultsByKey);
        $trustScore = $this->weightedScore($trustWeights, $resultsByKey);
        $launchScore = (int) round(($seoScore * 0.4) + ($aiScore * 0.35) + ($trustScore * 0.25));

        return [$seoScore, $aiScore, $trustScore, min(100, $launchScore)];
    }

    private function weightedScore(array $weights, array $resultsByKey): int
    {
        $totalWeight = array_sum($weights);
        $score = 0.0;

        foreach ($weights as $key => $weight) {
            $status = $resultsByKey[$key]['status'] ?? 'warning';
            $multiplier = match ($status) {
                'pass' => 1.0,
                'warning' => 0.55,
                'fail' => 0.0,
                default => 0.4,
            };

            $score += $weight * $multiplier;
        }

        return (int) round(($score / max(1, $totalWeight)) * 100);
    }

    private function statusLabel(int $launchScore): string
    {
        return match (true) {
            $launchScore >= 90 => 'Excellent score',
            $launchScore >= 75 => 'Good score',
            $launchScore >= 55 => 'Fair score',
            default => 'Poor score',
        };
    }

    private function catalog(): array
    {
        return [
            'meta_information' => [
                'label' => 'Meta Information',
                'checks' => [
                    'title_tag' => ['label' => 'Title Tag', 'description' => 'Checks whether the homepage title exists, looks usable, and fits a recommended snippet length.', 'fix' => 'Add a unique <title> tag describing the main page intent in about 30-60 characters.'],
                    'meta_description' => ['label' => 'Meta Description', 'description' => 'Checks for a usable description in search results and previews, including recommended snippet length.', 'fix' => 'Add a concise meta description that explains the page value in about 120-160 characters.'],
                    'canonical_url' => ['label' => 'Canonical URL', 'description' => 'Checks whether the page declares a canonical destination.', 'fix' => 'Add a canonical link pointing to the preferred public URL for this page.'],
                    'favicon' => ['label' => 'Favicon', 'description' => 'Checks whether the page head includes a favicon.', 'fix' => 'Add favicon links in the page head so the site has a branded browser tab and richer previews.'],
                    'viewport_meta' => ['label' => 'Viewport Meta', 'description' => 'Checks for mobile viewport configuration.', 'fix' => 'Add a viewport meta tag such as width=device-width, initial-scale=1 for mobile-friendly rendering.'],
                    'html_lang' => ['label' => 'HTML Lang', 'description' => 'Checks whether the document language is declared.', 'fix' => 'Set the HTML lang attribute to the primary page language, such as en or en-US.'],
                ],
            ],
            'content_structure' => [
                'label' => 'Content Structure',
                'checks' => [
                    'topic_alignment' => ['label' => 'Title, H1 and URL alignment', 'description' => 'Compares the topic words in the title, primary heading, and URL.', 'fix' => 'Use a descriptive title and heading that agree on the page topic. Review word differences in context.'],
                    'h1_tag' => ['label' => 'H1 Tag', 'description' => 'Checks for a primary heading.', 'fix' => 'Add one clear H1 that states the page topic or value proposition.'],
                    'heading_hierarchy' => ['label' => 'Heading Hierarchy', 'description' => 'Checks whether the page uses multiple heading levels.', 'fix' => 'Organize the page with a single H1 and supporting H2/H3 sections so the content is easier to scan.'],
                    'image_alt_text' => ['label' => 'Image Alt Text', 'description' => 'Checks whether images include alt text coverage.', 'fix' => 'Add short descriptive alt text to meaningful images and keep decorative images empty with alt="".'],
                ],
            ],
            'technical_optimization' => [
                'label' => 'Technical Optimization',
                'checks' => [
                    'page_status' => ['label' => 'Page Status', 'description' => 'Checks whether the submitted page loads successfully.', 'fix' => 'Make sure the page returns a successful response, remove broken redirects, and confirm the URL is publicly reachable.'],
                    'https' => ['label' => 'HTTPS', 'description' => 'Checks whether the final page is served over HTTPS.', 'fix' => 'Enable SSL and force the canonical version of the page to load over HTTPS.'],
                    'https_redirects' => ['label' => 'HTTPS Redirect', 'description' => 'Checks whether the submitted URL resolves cleanly to HTTPS.', 'fix' => 'Redirect all HTTP versions of the page to the matching HTTPS URL with a clean 301 redirect.'],
                    'indexability' => ['label' => 'Indexability', 'description' => 'Checks whether noindex directives are present.', 'fix' => 'Remove noindex directives from production pages that should appear in search and AI discovery.'],
                    'insecure_destinations' => ['label' => 'Mixed content and form security', 'description' => 'Looks for HTTP assets on HTTPS pages and insecure form destinations.', 'fix' => 'Serve resources over HTTPS and update insecure form destinations to HTTPS.'],
                    'llms_txt' => ['label' => 'Optional llms.txt', 'description' => 'Reports whether the site serves readable text at /llms.txt.'],
                    'security_headers' => ['label' => 'Security Headers', 'description' => 'Checks for common hardening headers on the response.', 'fix' => 'Add headers such as Strict-Transport-Security, X-Content-Type-Options, Referrer-Policy, and X-Frame-Options where appropriate.'],
                    'compression' => ['label' => 'Compression', 'description' => 'Checks whether the page response appears compressed.', 'fix' => 'Enable Brotli or gzip compression on the web server for HTML, CSS, JS, and other text responses.'],
                    'robots_txt' => ['label' => 'robots.txt', 'description' => 'Checks whether robots.txt is available at the site root.', 'fix' => 'Publish a robots.txt file at the site root and make sure it does not block important launch pages.'],
                    'sitemap_xml' => ['label' => 'Sitemap.xml', 'description' => 'Checks whether sitemap.xml is available at the site root.', 'fix' => 'Publish a sitemap.xml file and include the canonical public pages you want crawled.'],
                ],
            ],
            'accessibility_basics' => [
                'label' => 'Accessibility Basics',
                'checks' => [
                    'form_labels' => ['label' => 'Form Labels', 'description' => 'Checks for labels on visible form controls.', 'fix' => 'Associate every visible form field with a label or accessible aria-label/aria-labelledby text.'],
                    'landmarks' => ['label' => 'Landmarks', 'description' => 'Checks for semantic layout landmarks like main and nav.', 'fix' => 'Use semantic landmarks like header, nav, main, and footer so the page structure is easier to understand.'],
                ],
            ],
            'social_and_rich_results' => [
                'label' => 'Social & Rich Results',
                'checks' => [
                    'open_graph_basics' => ['label' => 'Open Graph Basics', 'description' => 'Checks for core social-sharing metadata, including recommended title and description lengths.', 'fix' => 'Add og:title, og:description, and og:type tags, and keep og:title around 30-60 characters and og:description around 120-160 characters.'],
                    'open_graph_image' => ['label' => 'Open Graph Image', 'description' => 'Checks whether a social preview image is present.', 'fix' => 'Add a branded og:image that looks good when the page is shared on social platforms or chat apps.'],
                    'twitter_card' => ['label' => 'Twitter Card', 'description' => 'Checks whether a Twitter card tag is present.', 'fix' => 'Add a twitter:card tag, ideally summary_large_image if you have a preview image.'],
                    'structured_data' => ['label' => 'Structured Data', 'description' => 'Checks for JSON-LD that parses as an object or array of objects.', 'fix' => 'Fix malformed JSON-LD or add relevant schema markup that matches the page content.'],
                ],
            ],
            'links_analysis' => [
                'label' => 'Links Analysis',
                'checks' => [
                    'internal_links' => ['label' => 'Internal Links', 'description' => 'Checks whether the page links deeper into the site.', 'fix' => 'Add internal links to important pages like pricing, docs, features, contact, or product detail sections.'],
                    'external_links' => ['label' => 'External Links', 'description' => 'Checks whether the page links out when relevant.', 'fix' => 'Link out where it adds trust or context, such as app stores, documentation, status pages, or social proof sources.'],
                    'privacy_contact' => ['label' => 'Trust Links', 'description' => 'Checks for privacy, contact, support, or similar trust paths.', 'fix' => 'Add visible links to privacy, contact, support, about, or security pages to strengthen trust signals.'],
                ],
            ],
            'ai_and_launch_signals' => [
                'label' => 'AI & Launch Signals',
                'checks' => [
                    'primary_cta' => ['label' => 'Primary CTA', 'description' => 'Checks whether the page has a clear call to action.', 'fix' => 'Add one obvious primary CTA near the top of the page, such as Get started, Book demo, or Try it free.'],
                    'unique_viewpoint' => ['label' => 'Unique Viewpoint', 'description' => 'Checks for first-hand or differentiated messaging signals.', 'fix' => 'Add first-hand insight, proof, customer examples, or founder perspective so the page does not read like generic marketing copy.'],
                    'content_clarity' => ['label' => 'Content Clarity', 'description' => 'Checks whether the page has enough readable structure and depth.', 'fix' => 'Break the page into clearer sections with supporting copy, headings, and direct explanations of what the product does.'],
                    'media_support' => ['label' => 'Media Support', 'description' => 'Checks whether the page uses supporting imagery or video.', 'fix' => 'Add screenshots, product visuals, or a short explainer video that helps visitors understand the product faster.'],
                    'crawlable_content' => ['label' => 'Crawlable Content', 'description' => 'Checks whether useful text is present in the HTML response.', 'fix' => 'Make sure the main page copy is present in the server-rendered HTML and not only injected after JavaScript loads.'],
                    'javascript_dependency' => ['label' => 'JavaScript Dependency', 'description' => 'Checks whether the page looks too dependent on JS for visible content.', 'fix' => 'Reduce reliance on client-side rendering for key homepage content or add server-side rendering/prerendering for the important sections.'],
                ],
            ],
            'browser' => [
                'label' => 'Browser measurements',
                'checks' => LaunchReadinessBrowserChecks::catalog(),
            ],
        ];
    }
}
