<?php

namespace App\Services;

use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

class LaunchReadinessPageChecks
{
    public function topicAlignment(DOMXPath $page, string $title, string $url): array
    {
        $h1 = trim((string) $page->evaluate('string((//h1)[1])'));
        $slug = basename(rawurldecode(parse_url($url, PHP_URL_PATH) ?: ''));
        $words = static fn (string $text): array => array_diff(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            ['the', 'and', 'for', 'with', 'your', 'from', 'this', 'home', 'page', 'of', 'to', 'a'],
        );
        $titleWords = $words($title);
        $headingWords = $words($h1);
        $slugWords = $words($slug);
        $evidence = [
            'Title: '.Str::limit($title, 180),
            'H1: '.Str::limit($h1, 180),
        ];

        if ($titleWords === [] || $headingWords === []) {
            return $this->result('not_measured', 'A usable title and H1 are needed to compare topics.', $evidence);
        }

        if ($slugWords !== []) {
            $evidence[] = 'URL segment: '.Str::limit($slug, 180);
        }
        if (array_intersect($titleWords, $headingWords) === []
            || (count($slugWords) >= 2 && array_intersect(array_merge($titleWords, $headingWords), $slugWords) === [])) {
            return $this->result('warning', 'Review whether the title, H1, and URL describe the same topic. This check compares words and can miss synonyms.', $evidence);
        }

        return $this->result('pass', 'The title and H1 share topic words.', $evidence);
    }

    public function insecureDestinations(DOMXPath $page, string $url): array
    {
        $base = new Uri($url);
        $baseHref = trim((string) $page->evaluate('string((//base[@href])[1]/@href)'));
        try {
            $base = UriResolver::resolve($base, new Uri($baseHref));
        } catch (\InvalidArgumentException) {
            // Use the document URL when the base URL is invalid.
        }
        $mixed = 0;
        $insecureForms = 0;
        $evidence = [];
        if (str_starts_with($url, 'http:')) {
            $insecureForms = (int) $page->evaluate('count(//form[not(@action) or normalize-space(@action)=""])');
            if ($insecureForms > 0) {
                $evidence[] = "{$insecureForms} form(s) submit to the current HTTP page.";
            }
        }
        $attributes = '//script/@src|//iframe/@src|//img/@src|//img/@srcset|//audio/@src|//video/@src|//video/@poster'
            .'|//source/@src|//source/@srcset|//embed/@src|//object/@data|//link[@rel="stylesheet" or @rel="preload" or @rel="modulepreload"]/@href'
            .'|//form/@action|//*[@formaction]/@formaction';
        foreach ($page->query($attributes) as $attribute) {
            $form = in_array($attribute->name, ['action', 'formaction'], true);
            $value = trim($attribute->value);
            if ($value === '') {
                continue;
            }
            $values = $attribute->name === 'srcset'
                ? (preg_match_all('~https?://[^\s,]+~i', $value, $matches) ? $matches[0] : [])
                : [$value];

            foreach ($values as $candidate) {
                try {
                    $target = UriResolver::resolve($base, new Uri($candidate));
                } catch (\InvalidArgumentException) {
                    continue;
                }
                if ($target->getScheme() !== 'http' || (! $form && ! str_starts_with($url, 'https:'))) {
                    continue;
                }

                $mixed += (int) ! $form;
                $insecureForms += (int) $form;
                if (count($evidence) < 10) {
                    $evidence[] = $attribute->ownerElement->tagName.'['.$attribute->name.'] · '.Str::limit((string) $target->withUserInfo('')->withQuery('')->withFragment(''), 240);
                }
            }
        }

        return $this->result($insecureForms > 0 ? 'fail' : ($mixed > 0 ? 'warning' : 'pass'),
            "HTML declares {$mixed} mixed-content resource(s) and {$insecureForms} insecure form destination(s).", $evidence);
    }

    public function llmsText(?Response $response): array
    {
        $available = $response?->successful()
            && trim($response->body()) !== ''
            && ! preg_match('~<(?:!doctype|html|head|body)\b~i', substr($response->body(), 0, 1024));
        $observation = $available ? 'Found readable content at /llms.txt.'
            : ($response ? '/llms.txt did not return readable text (HTTP '.$response->status().').' : 'No response was available for /llms.txt.');

        return $this->result('info', $observation.' This file is optional.');
    }

    public function robots(?Response $response, string $url): array
    {
        if (! $response?->successful()) {
            return $this->result('warning', $response ? 'robots.txt returned HTTP '.$response->status().'.' : 'No response was received for robots.txt.');
        }

        $groups = [];
        $agents = [];
        $rules = [];
        foreach (preg_split('/\R/', ltrim(substr($response->body(), 0, 512000), "\xEF\xBB\xBF")) ?: [] as $line) {
            if (! preg_match('/^\s*(user-agent|allow|disallow)\s*:\s*([^#]*)/i', $line, $match)) {
                continue;
            }
            $directive = strtolower($match[1]);
            $value = trim($match[2]);
            if ($directive === 'user-agent') {
                if ($rules !== []) {
                    $groups[] = [$agents, $rules];
                    $agents = $rules = [];
                }
                $agents[] = strtolower($value);
            } elseif ($agents !== []) {
                $rules[] = [$directive, $value];
            }
        }
        if ($agents !== []) {
            $groups[] = [$agents, $rules];
        }
        if ($groups === []) {
            return $this->result('warning', 'robots.txt contains no recognizable user-agent groups.');
        }

        $path = (parse_url($url, PHP_URL_PATH) ?: '/').(($query = parse_url($url, PHP_URL_QUERY)) !== null ? '?'.$query : '');
        $blocked = [];
        foreach (['*', 'googlebot', 'bingbot'] as $agent) {
            $specific = array_filter($groups, fn ($group) => in_array($agent, $group[0], true));
            $applicable = $specific ?: array_filter($groups, fn ($group) => in_array('*', $group[0], true));
            $winner = null;
            $best = -1;
            foreach ($applicable as [, $groupRules]) {
                foreach ($groupRules as [$directive, $value]) {
                    if ($value === '' || strlen($value) > 2048 || substr_count($value, '*') > 12) {
                        continue;
                    }
                    $anchored = str_ends_with($value, '$');
                    $regex = str_replace('\\*', '.*', preg_quote($anchored ? substr($value, 0, -1) : $value, '~'));
                    $specificity = strlen(str_replace(['*', '$'], '', $value));
                    if (preg_match('~^'.$regex.($anchored ? '$' : '').'~D', $path)
                        && ($specificity > $best || ($specificity === $best && $directive === 'allow'))) {
                        $winner = [$directive, $value];
                        $best = $specificity;
                    }
                }
            }
            if (($winner[0] ?? null) === 'disallow') {
                $blocked[] = $agent.' · Disallow: '.Str::limit($winner[1], 180);
            }
        }

        return $blocked === []
            ? $this->result('pass', 'No matching block was found for the scanned URL in the wildcard, Googlebot, or Bingbot rules.')
            : $this->result('warning', 'robots.txt has a matching block for the scanned URL. Confirm whether the restriction is intentional.', $blocked);
    }

    public function sitemap(?Response $response): array
    {
        if (! $response?->successful()) {
            return $this->result('warning', $response ? 'sitemap.xml returned HTTP '.$response->status().'.' : 'No response was received for sitemap.xml.');
        }

        $body = $response->body();
        $xml = strlen($body) <= 10_000_000 && ! preg_match('/<!DOCTYPE/i', $body)
            ? @simplexml_load_string($body, options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)
            : false;
        $entry = match ($xml !== false ? $xml->getName() : '') {
            'urlset' => 'url',
            'sitemapindex' => 'sitemap',
            default => null,
        };
        if ($entry === null) {
            return $this->result('warning', 'The response could not be validated as a sitemap or sitemap index.');
        }

        $children = $xml->{$entry};
        $count = count($children);
        $invalid = 0;
        $sample = 0;
        foreach ($children as $item) {
            if (++$sample > 1000) {
                break;
            }
            $loc = trim((string) $item->loc);
            if (! filter_var($loc, FILTER_VALIDATE_URL) || ! in_array(parse_url($loc, PHP_URL_SCHEME), ['http', 'https'], true)) {
                $invalid++;
            }
        }
        $sample = min($count, 1000);
        $summary = "Found {$count} sitemap entries. Checked {$sample} locations and found {$invalid} invalid.";
        if ($entry === 'sitemap') {
            $summary .= ' Child sitemaps were not fetched.';
        }

        return $this->result($count === 0 || $invalid > 0 || $count > 50000 ? 'warning' : 'pass', $summary);
    }

    public function schemaEvidence(array $entities, string $pageText): array
    {
        $normalized = static fn (string $text): string => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(strip_tags($text))) ?? '');
        $visible = ' '.$normalized($pageText).' ';
        $evidence = [];

        foreach ($entities as $entity) {
            $types = (array) ($entity['@type'] ?? []);
            if (! array_intersect($types, ['WebPage', 'Product', 'SoftwareApplication', 'Article', 'BlogPosting', 'NewsArticle', 'Question', 'Recipe', 'Event'])) {
                continue;
            }

            $label = $entity['headline'] ?? $entity['name'] ?? null;
            if (is_string($label) && mb_strlen($normalized($label)) >= 4 && ! str_contains($visible, ' '.$normalized($label).' ')) {
                $evidence[] = 'Structured name not found verbatim in page text: '.Str::limit($label, 180);
            }
        }

        return array_slice(array_values(array_unique($evidence)), 0, 8);
    }

    private function result(string $status, string $summary, array $evidence = []): array
    {
        return ['status' => $status, 'summary' => $summary, 'meta' => ['evidence' => $evidence]];
    }
}
