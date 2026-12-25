<?php

namespace App\Services;

use App\Models\NewsletterIssue;
use App\Models\Product;
use App\Support\ProductLogo;
use App\Support\WeeklyDiscovery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WeeklyNewsletter
{
    public function __construct(private ProductRankingService $ranking) {}

    public function generate(Carbon $date): NewsletterIssue
    {
        $start = $date->copy()->startOfWeek(Carbon::MONDAY);
        $week = $start->toDateString();
        if ($start->copy()->endOfWeek(Carbon::SUNDAY)->isFuture()) {
            throw ValidationException::withMessages(['week' => 'Select a completed week.']);
        }
        if ($existing = NewsletterIssue::where('week', $week)->first()) {
            return $existing;
        }
        $snapshot = resource_path("newsletters/$week.json");
        $draft = is_file($snapshot) ? json_decode(file_get_contents($snapshot), true, 512, JSON_THROW_ON_ERROR) : $this->build($start);

        return NewsletterIssue::firstOrCreate(['week' => $week], $draft);
    }

    private function build(Carbon $start): array
    {
        $end = $start->copy()->endOfWeek(Carbon::SUNDAY);
        $recent = NewsletterIssue::where('sent_at', '>=', now()->subDays(90))->get(['content'])
            ->flatMap(fn ($issue) => array_column($issue->content['picks'], 'slug'))->all();
        $ids = $this->ranking->organicWeekProductIds($start, $end);
        $products = Product::with(['categories.types', 'media'])->whereIn('id', $ids)->whereNotIn('slug', $recent)
            ->where('approved', true)->where('is_published', true)->effectivePublishedBetween($start, $end)->get()->keyBy('id');
        $candidates = [];
        foreach ($ids as $id) {
            if (! $product = $products->get($id)) {
                continue;
            }
            $image = $product->media->firstWhere('type', 'screenshot');
            $blurb = $product->product_page_tagline ?: $product->tagline ?: $product->meta_description ?: $product->description;
            $candidates[$product->slug] = [
                'name' => $product->name, 'logo' => ProductLogo::url($product),
                'image' => $image?->medium_url ?: $image?->url,
                'price' => implode(' / ', WeeklyDiscovery::facets($product)['pricing']) ?: 'Check pricing',
                'blurb' => Str::limit(Str::squish(html_entity_decode(strip_tags((string) $blurb))), 210),
            ];
        }
        if (! $candidates) {
            throw ValidationException::withMessages(['week' => 'No eligible published launches for this week.']);
        }
        $picks = [];
        foreach (array_slice($candidates, 0, 5, true) as $slug => $item) {
            $picks[] = ['slug' => (string) $slug, 'blurb' => $item['blurb']];
        }
        $count = count($picks);
        $first = $candidates[$picks[0]['slug']]['name'];
        $content = [
            'subject' => Str::limit("$first and this week’s software picks", 95),
            'preheader' => 'This week’s software picks and what they cost.',
            'heading' => $count === 1 ? 'One new tool to explore' : "$count tools worth exploring",
            'intro' => "This week’s shortlist starts with $first. Here’s what you can do with each tool.",
            'picks' => $picks, 'alternative' => $picks[0]['slug'],
            'comparison' => '', 'tip' => '',
            'closing' => 'Which tool would you add to this list? Hit reply and tell me.',
        ];

        return compact('content','candidates');
    }
}
