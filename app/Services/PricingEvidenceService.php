<?php

namespace App\Services;

use Illuminate\Support\Str;

class PricingEvidenceService
{
    public function extract(string $source): array
    {
        $evidence = ['monthly_subscription' => [], 'yearly_subscription' => [], 'free_plan' => [], 'paid_plan' => []];
        $blocks = preg_split('/(?=^Source: )/m', $source, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($blocks as $block) {
            preg_match('/^Source: (\S+)/', $block, $url);
            $patterns = [
                'monthly_subscription' => '~(?:[$€£]\s*|\b(?:USD|EUR|GBP)\s+)(\d+(?:[.,]\d+)?)\s*(?:/\s*|per\s+)(?:month|mo)\b~iu',
                'yearly_subscription' => '~(?:[$€£]\s*|\b(?:USD|EUR|GBP)\s+)(\d+(?:[.,]\d+)?)\s*(?:/\s*|per\s+)(?:year|yr)\b~iu',
                'free_plan' => '~\bfree\s+(?:plan|tier|mode|forever)\b~iu',
                'paid_plan' => '~\bpaid\s+(?:plan|tier|subscription)s?\b~iu',
            ];
            foreach ($patterns as $kind => $pattern) {
                preg_match_all($pattern, $block, $matches, PREG_OFFSET_CAPTURE);
                foreach ($matches[0] as $index => [$quote, $offset]) {
                    if (str_ends_with($kind, '_subscription') && (float) str_replace(',', '.', $matches[1][$index][0]) <= 0) {
                        continue;
                    }
                    // Keep the original surrounding text so claims can be reviewed in context.
                    $evidence[$kind][] = ['quote' => $quote, 'context' => mb_strcut($block, max(0, $offset - 80), strlen($quote) + 160, 'UTF-8'), 'source_url' => $url[1] ?? null];
                }
            }
        }

        return $evidence;
    }

    public function supportsFreeOffer(string $source, string $quote): bool
    {
        $quote = Str::squish($quote);
        if (! preg_match('/\bfree\b|(?:[$€£]|\b(?:USD|EUR|GBP)\s+)\s*0(?:[.,]00)?(?![\d.,])/iu', $quote)
            || $this->isPreviewOnly($quote)) {
            return false;
        }

        $source = Str::squish($source);
        $offset = 0;
        while (($match = strpos($source, $quote, $offset)) !== false) {
            $context = mb_strcut($source, max(0, $match - 55), strlen($quote) + 200, 'UTF-8');
            if (! $this->isPreviewOnly($context)) {
                return true;
            }
            $offset = $match + strlen($quote);
        }

        return false;
    }

    private function isPreviewOnly(string $text): bool
    {
        return preg_match('/\b(?:free\s+(?:trial|preview|demo|sample)s?|try (?:it )?for free|watermarked\s+preview|preview\s+only|no\s+downloads?|downloads?\s+(?:require|are only available with)\s+(?:a\s+)?(?:payment|purchase|paid))\b/iu', $text) === 1;
    }

    public function supportsCurrentFreemium(string $source, string $quote): bool
    {
        $quote = Str::squish($quote);
        if ($quote === '' || ! str_contains(Str::squish($source), $quote)) {
            return false;
        }

        $evidence = $this->extract($source);
        if (! array_filter($evidence['free_plan'], fn (array $free) => ! $this->isPreviewOnly($free['context']))) {
            return false;
        }

        foreach (array_merge($evidence['monthly_subscription'], $evidence['yearly_subscription'], $evidence['paid_plan']) as $paid) {
            if (! str_contains($quote, $paid['quote'])) {
                continue;
            }

            if (preg_match('/\b(?:coming soon|coming later|is coming|launch(?:es|ing) soon|wait[ -]?list|pre[ -]?order|planned|upcoming|not (?:yet )?(?:available|launched)|no paid (?:plans?|tiers?|subscriptions?)|will (?:cost|launch|be available))\b/iu', $paid['context'].' '.$quote)) {
                continue;
            }

            if (in_array($paid, $evidence['paid_plan'], true)
                && ! preg_match('/\b(?:paid (?:plans?|tiers?|subscriptions?) (?:are |is )?(?:available(?: now)?|start(?:s)? at)|upgrade to (?:a |the )?paid (?:plan|tier|subscription))\b/iu', $quote)) {
                continue;
            }

            return true;
        }

        return false;
    }

    public function supportingQuotes(string $category, array $evidence): array
    {
        return match (mb_strtolower(trim($category))) {
            'subscription' => array_merge($evidence['monthly_subscription'], $evidence['yearly_subscription']),
            'monthly subscription' => $evidence['monthly_subscription'],
            'annual subscription', 'yearly subscription' => $evidence['yearly_subscription'],
            'freemium' => $evidence['free_plan'] !== [] && ($evidence['paid_plan'] !== [] || $evidence['monthly_subscription'] !== [] || $evidence['yearly_subscription'] !== [])
                ? array_merge($evidence['free_plan'], $evidence['paid_plan'], $evidence['monthly_subscription'], $evidence['yearly_subscription']) : [],
            default => [],
        };
    }
}
