<?php

namespace App\Services;

use Illuminate\Support\Str;

class LaunchReadinessBrowserChecks
{
    public static function catalog(): array
    {
        return [
            'text_contrast' => ['label' => 'Rendered text contrast', 'description' => 'Uses axe to measure text contrast at desktop and mobile widths.', 'fix' => 'Review the affected text and increase foreground and background contrast.'],
            'axe_accessibility' => ['label' => 'Rendered controls and touch targets', 'description' => 'Uses axe to check accessible names, labels, and minimum target size.', 'fix' => 'Give affected controls accessible names and enough target size or spacing.'],
            'responsive_layout' => ['label' => 'Rendered responsive layout', 'description' => 'Measures horizontal overflow and samples visible controls for sticky or fixed obstructions.', 'fix' => 'Constrain overflowing content and reposition overlapping overlays.'],
            'browser_performance' => ['label' => 'Rendered load performance', 'description' => 'Reports synthetic timings, network requests, and third-party origins.', 'fix' => 'Investigate the loading waterfall, especially heavy assets and unnecessary third-party requests.'],
            'browser_errors' => ['label' => 'Browser runtime errors', 'description' => 'Records uncaught page exceptions during the browser scan.', 'fix' => 'Reproduce the page load in DevTools and resolve uncaught exceptions.'],
        ];
    }

    public static function results(array $measurements): array
    {
        $results = array_fill_keys(array_keys(self::catalog()), [
            'status' => 'not_measured',
            'summary' => 'Not measured. The renderer did not return this browser measurement.',
        ]);
        $viewports = array_slice((array) ($measurements['viewports'] ?? []), 0, 2);

        foreach (['contrast' => 'text_contrast', 'axe' => 'axe_accessibility'] as $metric => $key) {
            $count = $review = $measured = 0;
            $evidence = [];
            foreach ($viewports as $viewport) {
                $data = $viewport[$metric] ?? null;
                if (! is_array($data) || ! is_int($data['count'] ?? null)) {
                    continue;
                }
                $measured++;
                $count += max(0, $data['count']);
                $review += max(0, (int) ($data['needsReview'] ?? 0));
                $label = ($viewport['name'] ?? '') === 'Mobile' ? 'Mobile' : 'Desktop';
                foreach (self::evidence($data['evidence'] ?? []) as $finding) {
                    $evidence[] = $label.' · '.$finding;
                }
            }
            if ($measured > 0) {
                $status = match (true) {
                    $metric === 'contrast' && $count > 0 => 'fail',
                    $count > 0 || $review > 0 => 'warning',
                    $measured === 2 => 'pass',
                    default => 'not_measured',
                };
                $finding = $metric === 'contrast'
                    ? $count.' confirmed contrast '.Str::plural('failure', $count)
                    : $count.' affected '.Str::plural('sample', $count);
                $reviewSummary = $review === 1 ? '1 sample needs manual review.' : "{$review} samples need manual review.";
                $summary = $finding.'. '.$reviewSummary;
                $results[$key] = self::result($status, "Measured {$measured} of 2 viewports. ".$summary, $evidence);
                if ($metric === 'contrast' && $count === 0 && $review > 0) {
                    $results[$key]['fix'] = 'Check the text against its actual background in a browser before changing any colors.';
                }
            }
        }

        $layout = [];
        $hasLayoutIssue = false;
        foreach ($viewports as $viewport) {
            $data = $viewport['layout'] ?? null;
            if (! is_int($data['overflow'] ?? null) || ! is_int($data['width'] ?? null)) {
                continue;
            }
            $label = ($viewport['name'] ?? '') === 'Mobile' ? 'Mobile' : 'Desktop';
            $blocked = self::evidence($data['blocked'] ?? []);
            $overflow = max(0, $data['overflow']);
            $layout[] = "{$label} ({$data['width']}px) · {$overflow}px horizontal overflow, ".count($blocked).' potentially blocked controls.';
            if ($blocked !== []) {
                $layout[] = $label.' · '.implode(', ', $blocked);
            }
            $hasLayoutIssue = $hasLayoutIssue || $overflow > 1 || $blocked !== [];
        }
        if ($layout !== []) {
            $results['responsive_layout'] = self::result(
                $hasLayoutIssue ? 'warning' : (count($layout) === 2 ? 'pass' : 'not_measured'),
                $hasLayoutIssue ? 'Review horizontal overflow or controls covered by a fixed or sticky layer.' : 'No overflow or covered controls were detected in measured viewports.',
                $layout,
            );
        }

        $performance = $measurements['performance'] ?? null;
        if (is_int($performance['requests'] ?? null) && is_int($performance['domContentLoadedMs'] ?? null)) {
            $lcp = is_int($performance['lcpMs'] ?? null) ? $performance['lcpMs'] : null;
            $load = is_int($performance['loadMs'] ?? null) ? $performance['loadMs'].' ms' : 'not captured';
            $origins = max(0, (int) ($performance['thirdPartyOriginCount'] ?? 0));
            $summary = "DOMContentLoaded {$performance['domContentLoadedMs']} ms. Load {$load}. LCP ".($lcp === null ? 'not captured' : "{$lcp} ms")
                .". {$performance['requests']} requests across {$origins} third-party origins. Synthetic desktop measurement.";
            $results['browser_performance'] = self::result($lcp !== null && $lcp > 2500 ? 'warning' : 'info', $summary,
                self::evidence($performance['thirdPartyOrigins'] ?? []));
        }

        if (is_array($measurements['errors'] ?? null)) {
            $errors = self::evidence($measurements['errors']);
            $results['browser_errors'] = self::result($errors === [] ? 'pass' : 'warning',
                $errors === [] ? 'No uncaught page exceptions were captured.' : count($errors).' uncaught page exceptions captured (sample capped at 20).',
                $errors);
        }

        return $results;
    }

    private static function evidence(mixed $items): array
    {
        return array_values(array_map(fn ($item) => Str::limit(trim($item), 300),
            array_filter(array_slice((array) $items, 0, 20), 'is_string')));
    }

    private static function result(string $status, string $summary, array $evidence): array
    {
        return ['status' => $status, 'summary' => $summary, 'meta' => ['evidence' => $evidence]];
    }
}
