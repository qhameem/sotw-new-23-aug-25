<?php

namespace App\Models;

use App\Helpers\HtmlHelper;
use App\Services\ProductFactsExtractor;
use App\Support\CategoryTypeRegistry;
use App\Support\ProductLogo;
use App\Support\ProductMediaSeo;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Sitemap\Contracts\Sitemapable;
use Spatie\Sitemap\Tags\Url;

class Product extends Model implements Sitemapable
{
    use HasFactory;

    public const AUTO_UPVOTE_VIEW_THRESHOLD = 4;

    public const AUTO_UPVOTE_OUTBOUND_CLICK_THRESHOLD = 2;

    public const PASSIVE_AUTO_UPVOTE_WINDOW_DAYS = 14;

    protected $fillable = [
        'name',
        'slug',
        'tagline',
        'product_page_tagline',
        'description',
        'facts_json',
        'summary',
        'features',
        'best_for_text',
        'not_for_text',
        'faq',
        'seo_title',
        'meta_description',
        'generation_status',
        'generation_noindex',
        'generation_review_required',
        'description_format',
        'product_facts',
        'content_test_group',
        'content_test_started_at',
        'link',
        'maker_links',
        'sell_product',
        'asking_price',
        'x_account',
        'logo',
        'user_id',
        'votes_count',
        'outbound_clicks_count',
        'approved',
        'is_promoted',
        'promoted_position',
        'is_published',
        'published_at',
        'has_pending_edits',
        'proposed_logo_path',
        'proposed_additional_image',
        'proposed_screenshot_path',
        'proposed_screenshot_thumb_path',
        'proposed_screenshot_medium_path',
        'proposed_name',
        'proposed_link',
        'proposed_video_url',
        'proposed_x_account',
        'proposed_sell_product',
        'proposed_asking_price',
        'proposed_maker_links',
        'proposed_product_page_tagline',
        'video_url',
        'last_edited_by_id',
        'operating_system',
        'application_category',
        'price',
        'currency',
        'submission_type',
        'badge_verified',
        'badge_verified_at',
        'badge_consecutive_failures',
        'badge_placement_url',
        'badge_warning_sent_at',
        'badge_reminder_day',
        'badge_next_check_at',
        'hosting_provider',
        'hosting_details',
        'proposed_hosting_details',
        'domain_registrar',
        'proposed_hosting_provider',
        'proposed_domain_registrar',
        'pricing_page_url',
        'proposed_pricing_page_url',
        'comparison_product_ids',
        'alternative_product_ids',
    ];

    protected $casts = [
        'proposed_additional_image' => 'array',
        'hosting_details' => 'array',
        'proposed_hosting_details' => 'array',
        'approved' => 'boolean',
        'is_promoted' => 'boolean',
        'is_published' => 'boolean',
        'has_pending_edits' => 'boolean',
        'published_at' => 'datetime',
        'badge_verified' => 'boolean',
        'badge_verified_at' => 'datetime',
        'badge_warning_sent_at' => 'datetime',
        'badge_reminder_day' => 'integer',
        'badge_next_check_at' => 'datetime',
        'maker_links' => 'array',
        'sell_product' => 'boolean',
        'asking_price' => 'decimal:2',
        'proposed_sell_product' => 'boolean',
        'proposed_asking_price' => 'decimal:2',
        'proposed_maker_links' => 'array',
        'comparison_product_ids' => 'array',
        'alternative_product_ids' => 'array',
        'primary_use_case_id' => 'integer',
        'product_facts' => 'array',
        'facts_json' => 'array',
        'features' => 'array',
        'faq' => 'array',
        'generation_noindex' => 'boolean',
        'generation_review_required' => 'boolean',
        'content_test_started_at' => 'datetime',
    ];

    public function usesProductFacts(): bool
    {
        return $this->description_format === 'facts' && ! empty($this->product_facts);
    }

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($product) {
            if ($product->generation_status === 'draft') {
                $product->approved = false;
                $product->is_published = false;
                $product->generation_noindex = true;
                $product->generation_review_required = true;
            }
            if ($product->isDirty('hosting_provider') || $product->isDirty('hosting_details') || ($product->isDirty('link') && $product->hosting_details !== null)) {
                $product->hosting_details = \App\Support\HostingAttribution::normalize(
                    $product->hosting_provider, $product->hosting_details, $product->link
                );
            }
            if ($product->proposed_hosting_provider !== null || $product->proposed_hosting_details !== null) {
                $product->proposed_hosting_details = \App\Support\HostingAttribution::normalize(
                    $product->proposed_hosting_provider ?? $product->hosting_provider,
                    $product->proposed_hosting_details ?? $product->hosting_details,
                    $product->proposed_link ?? $product->link
                );
            }

            if ($product->description) {
                $product->description = HtmlHelper::addNofollowToLinks($product->description);
            }

            if ($product->description_format === 'facts') {
                if (empty($product->product_facts)) {
                    $product->product_facts = app(ProductFactsExtractor::class)->extract($product->description);
                }
                $product->content_test_group = 'B';
            } else {
                $product->description_format = 'full';
                $product->content_test_group = 'A';
            }

            if ($product->isDirty('description_format')) {
                $product->content_test_started_at = now();
            }
        });
    }

    protected $appends = ['logo_url'];

    public static function normalizeLink(?string $url): ?string
    {
        if (! is_string($url)) {
            return $url;
        }

        $url = trim($url);
        if ($url === '') {
            return $url;
        }

        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['host'])) {
            return $url;
        }

        $scheme = strtolower($parts['scheme'] ?? 'https');
        $host = strtolower($parts['host']);
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        $path = $parts['path'] ?? '';
        $path = $path === '/' ? '' : rtrim($path, '/');

        $normalized = $scheme.'://'.$host;

        if (isset($parts['port']) && ! in_array([$scheme, $parts['port']], [['http', 80], ['https', 443]], true)) {
            $normalized .= ':'.$parts['port'];
        }

        $normalized .= $path;

        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
            $query = collect($query)
                ->reject(fn ($_, $key) => str_starts_with(strtolower((string) $key), 'utm_'))
                ->all();

            if (! empty($query)) {
                ksort($query);
                $normalized .= '?'.http_build_query($query);
            }
        }

        if (! empty($parts['fragment'])) {
            $normalized .= '#'.$parts['fragment'];
        }

        return $normalized;
    }

    public static function equivalentLinkCandidates(?string $url): array
    {
        $normalized = self::normalizeLink($url);
        if (! is_string($normalized) || $normalized === '') {
            return [];
        }

        $normalized = preg_split('/[?#]/', $normalized, 2)[0];

        $parts = parse_url($normalized);
        if ($parts === false || ! isset($parts['host'])) {
            return [$normalized];
        }

        $scheme = $parts['scheme'] ?? 'https';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';
        $pathVariants = $path === '' ? ['', '/'] : [$path, rtrim($path, '/').'/'];
        $suffix = ! empty($parts['query']) ? '?'.$parts['query'] : '';
        $suffix .= ! empty($parts['fragment']) ? '#'.$parts['fragment'] : '';

        $hosts = [$parts['host'], 'www.'.$parts['host']];
        $candidates = [];

        foreach ($hosts as $host) {
            foreach ($pathVariants as $pathVariant) {
                $candidates[] = $scheme.'://'.$host.$port.$pathVariant.$suffix;
            }
        }

        return array_values(array_unique($candidates));
    }

    public function scopeMatchingLink(Builder $query, ?string $url): Builder
    {
        $candidates = self::equivalentLinkCandidates($url);

        return $query->where(function (Builder $query) use ($candidates) {
            $query->whereIn('link', $candidates);

            foreach ($candidates as $candidate) {
                $query->orWhere('link', 'like', $candidate.'?%')
                    ->orWhere('link', 'like', $candidate.'#%');
            }
        });
    }

    public const FINAL_BADGE_REMINDER = 14;

    public function badgeChecksPaused(): bool
    {
        return $this->submission_type === 'badge' && ! $this->is_published
            && $this->badge_reminder_day >= self::FINAL_BADGE_REMINDER;
    }

    public function scopeDueForPublicationCheck(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('submission_type')->orWhere('submission_type', '!=', 'badge')
                ->orWhere(function (Builder $badge) {
                    $badge->where('badge_reminder_day', '<', self::FINAL_BADGE_REMINDER)
                        ->where(fn (Builder $date) => $date->whereNull('badge_next_check_at')
                            ->orWhere('badge_next_check_at', '<=', now()));
                });
        });
    }

    public function badgeVerificationAttempts(): HasMany
    {
        return $this->hasMany(BadgeVerificationAttempt::class);
    }

    public static function normalizeXAccount(?string $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('~(?:https?://)?(?:www\.)?(?:x\.com|twitter\.com)/@?([A-Za-z0-9_]{1,15})~i', $value, $matches)) {
            return $matches[1];
        }

        $value = ltrim($value, '@');
        if (preg_match('/^([A-Za-z0-9_]{1,15})$/', $value, $matches)) {
            return $matches[1];
        }

        return $value;
    }

    public static function xProfileUrl(?string $value): ?string
    {
        $handle = static::normalizeXAccount($value);

        if (! $handle || ! preg_match('/^[A-Za-z0-9_]{1,15}$/', $handle)) {
            return null;
        }

        return 'https://x.com/'.$handle;
    }

    public function getLogoUrlAttribute()
    {
        if ($this->logo) {
            if (filter_var($this->logo, FILTER_VALIDATE_URL)) {
                return ProductLogo::isBlockedExternalFaviconUrl($this->logo)
                    ? null
                    : $this->logo;
            }

            $publicDisk = \Illuminate\Support\Facades\Storage::disk('public');

            if ($publicDisk->exists($this->logo)) {
                return \Illuminate\Support\Facades\Storage::url($this->logo);
            }

            return ProductLogo::fallbackUrl($this);
        }

        return null;
    }

    public function scopeSubmittedByRole($query, string $roleType)
    {
        if (! in_array($roleType, ['admin', 'non_admin'], true)) {
            return $query;
        }

        return $query->whereHas('user', function ($userQuery) use ($roleType) {
            if ($roleType === 'admin') {
                $userQuery->role('admin');
            } else {
                $userQuery->withoutRole('admin');
            }
        });
    }

    public function primaryUseCase(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'primary_use_case_id');
    }

    public function useCases(): \Illuminate\Database\Eloquent\Collection
    {
        $this->loadMissing('categories.types');

        return $this->categories->filter(fn (Category $category) => $category->types
            ->whereIn('name', CategoryTypeRegistry::namesFor(CategoryTypeRegistry::USE_CASE))->isNotEmpty())
            ->sortBy('pivot.id');
    }

    public function resolvePrimaryUseCase(): void
    {
        $cases = $this->useCases();
        if (! $cases->contains($this->primary_use_case_id)) {
            $this->primary_use_case_id = $cases->first()?->id;
        }
    }

    public function syncListingCategories(iterable $ids, bool $detach = true): void
    {
        $this->categories()->sync($ids, $detach);
        $this->unsetRelation('categories');
        $this->resolvePrimaryUseCase();
        if ($this->isDirty('primary_use_case_id')) {
            $this->save();
        }
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function lastEditor()
    {
        return $this->belongsTo(User::class, 'last_edited_by_id');
    }

    public function nonSubmittableCategoryIds(): array
    {
        $ids = $this->categories()->where('categories.submittable', false)->pluck('categories.id');

        if ($this->has_pending_edits) {
            $ids = $ids->merge($this->proposedCategories()->where('categories.submittable', false)->pluck('categories.id'));
        }

        return $ids->unique()->values()->all();
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class)->withPivot('id');
    }

    public function primaryBreadcrumbCategory(): ?Category
    {
        $categories = $this->relationLoaded('categories')
            ? $this->categories
            : $this->categories()->with('types')->get();

        $categories->loadMissing('types');

        return $categories
            ->sortByDesc(fn (Category $category) => $this->breadcrumbCategoryPriority($category))
            ->first();
    }

    protected function isPlatformBreadcrumbCategory(Category $category): bool
    {
        $typeNames = $category->types
            ->pluck('name')
            ->map(fn ($name) => Str::lower(trim((string) $name)));

        if ($typeNames->contains(Str::lower(CategoryTypeRegistry::primaryNameFor(CategoryTypeRegistry::PLATFORM)))) {
            return true;
        }

        return in_array(Str::lower(trim($category->name)), CategoryTypeRegistry::platformCategoryNames(), true);
    }

    protected function breadcrumbCategoryPriority(Category $category): int
    {
        $typeNames = $category->types
            ->pluck('name')
            ->map(fn ($name) => Str::lower(trim((string) $name)));

        $isPricing = $typeNames->contains('pricing');
        $isCategory = $typeNames->contains('category')
            || $typeNames->contains('software categories')
            || $typeNames->contains('software');
        $isBestFor = $typeNames->contains('best for');
        $isPlatform = $this->isPlatformBreadcrumbCategory($category);

        return match (true) {
            $isCategory && ! $isPlatform => 500,
            ! $isPricing && ! $isPlatform && $isBestFor => 400,
            ! $isPricing && ! $isPlatform => 300,
            $isCategory && $isPlatform => 200,
            ! $isPricing => 100,
            default => 0,
        };
    }

    public function softwareCategories()
    {
        return $this->belongsToMany(Category::class)
            ->whereHas('types', function ($query) {
                $query->whereIn('name', CategoryTypeRegistry::namesFor(CategoryTypeRegistry::SOFTWARE));
            });
    }

    public function proposedCategories()
    {
        return $this->belongsToMany(Category::class, 'product_category_proposed');
    }

    public function proposedTechStacks()
    {
        return $this->belongsToMany(TechStack::class, 'product_tech_stack_proposed');
    }

    public function userUpvotes()
    {
        return $this->hasMany(UserProductUpvote::class);
    }

    public function collectionItems(): HasMany
    {
        return $this->hasMany(ProductCollectionItem::class);
    }

    public function productCollections(): BelongsToMany
    {
        return $this->belongsToMany(ProductCollection::class, 'product_collection_items')
            ->withPivot(['comment'])
            ->withTimestamps();
    }

    public function weekStats(): HasMany
    {
        return $this->hasMany(ProductWeekStat::class);
    }

    public function launchStat(): HasOne
    {
        return $this->hasOne(ProductLaunchStat::class);
    }

    public function voteBreakdown(): array
    {
        $totalVotes = max(1, (int) ($this->votes_count ?? 0));
        $manualUpvotes = $this->manualUpvotesCountForBreakdown();
        $baseVotes = 1;

        $sources = [
            [
                'label' => 'Upvote button',
                'count' => $manualUpvotes,
                'description' => 'Votes from actual user upvote clicks.',
            ],
            [
                'label' => 'Base vote',
                'count' => $baseVotes,
                'description' => 'Legacy system vote floor kept for backward compatibility.',
            ],
        ];

        $attributedVotes = array_sum(array_column($sources, 'count'));
        $unattributedVotes = max(0, $totalVotes - $attributedVotes);

        if ($unattributedVotes > 0) {
            $sources[] = [
                'label' => 'Other',
                'count' => $unattributedVotes,
                'description' => 'Votes present in the total without a tracked source match.',
            ];
        }

        $sources = array_map(function (array $source) use ($totalVotes) {
            $percentage = $totalVotes > 0 ? round(($source['count'] / $totalVotes) * 100, 1) : 0.0;
            $source['percentage'] = $percentage;
            $source['percentage_label'] = rtrim(rtrim(number_format($percentage, 1), '0'), '.').'%';

            return $source;
        }, $sources);

        return [
            'total' => $totalVotes,
            'sources' => $sources,
        ];
    }

    protected function manualUpvotesCountForBreakdown(): int
    {
        if (array_key_exists('user_upvotes_count', $this->attributes)) {
            return (int) $this->attributes['user_upvotes_count'];
        }

        if ($this->relationLoaded('userUpvotes')) {
            return $this->userUpvotes->count();
        }

        return $this->userUpvotes()->count();
    }

    public function passiveAutoUpvotesAreAllowed(?Carbon $referenceTime = null): bool
    {
        $eligibleFrom = $this->published_at ?? $this->created_at;

        if (! $eligibleFrom) {
            return true;
        }

        $cutoff = ($referenceTime ?? now())->copy()->subDays(self::PASSIVE_AUTO_UPVOTE_WINDOW_DAYS);

        return $eligibleFrom->greaterThanOrEqualTo($cutoff);
    }

    public function rankingWeekStart(): Carbon
    {
        $reference = ($this->published_at ?? $this->created_at ?? now())->copy();

        return $reference->startOfWeek(Carbon::MONDAY);
    }

    public function launchWindowStart(): Carbon
    {
        return ($this->published_at ?? $this->created_at ?? now())->copy();
    }

    public function launchWindowEnd(): Carbon
    {
        return $this->launchWindowStart()->copy()->addHours(12);
    }

    public function isInLaunchWindow(?Carbon $referenceTime = null): bool
    {
        $at = ($referenceTime ?? now())->copy();

        return $at->betweenIncluded($this->launchWindowStart(), $this->launchWindowEnd());
    }

    public function weekRankingCacheKey(): string
    {
        return 'ranking:week:'.$this->rankingWeekStart()->toDateString().':organic';
    }

    public function rankingCacheKeys(): array
    {
        $publishedOn = ($this->published_at ?? $this->created_at ?? now())->copy();
        $weekStart = $publishedOn->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
        $dayStart = $publishedOn->copy()->startOfDay()->toDateString();
        $monthStart = $publishedOn->copy()->startOfMonth()->toDateString();
        $yearStart = $publishedOn->copy()->startOfYear()->toDateString();

        return [
            'ranking:date:'.$dayStart.':organic',
            'ranking:week:'.$weekStart.':organic',
            'ranking:month:'.$monthStart.':organic',
            'ranking:year:'.$yearStart.':organic',
        ];
    }

    public function premiumSpot()
    {
        return $this->hasOne(PremiumProduct::class);
    }

    public function media()
    {
        return $this->hasMany(ProductMedia::class);
    }

    public function techStacks()
    {
        return $this->belongsToMany(TechStack::class, 'product_tech_stack');
    }

    public function customCategorySubmissions()
    {
        return $this->hasMany(CustomCategorySubmission::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(ProductClaim::class);
    }

    public function getIsUpvotedByCurrentUserAttribute()
    {
        if (! Auth::check()) {
            return false;
        }

        if ($this->relationLoaded('userUpvotes')) {
            return $this->userUpvotes->contains('user_id', Auth::id());
        }

        return $this->userUpvotes()->where('user_id', Auth::id())->exists();
    }

    public function recordImpressionAndAutoUpvote(): void
    {
        DB::transaction(function () {
            $lockedProduct = static::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedProduct) {
                return;
            }

            $lockedProduct->impressions = (int) $lockedProduct->impressions + 1;

            static::withoutTimestamps(function () use ($lockedProduct) {
                $lockedProduct->save();
            });

            $this->impressions = $lockedProduct->impressions;
        });
    }

    public function recordOutboundClickAndAutoUpvote(): void
    {
        DB::transaction(function () {
            $lockedProduct = static::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedProduct) {
                return;
            }

            $lockedProduct->outbound_clicks_count = (int) $lockedProduct->outbound_clicks_count + 1;

            static::withoutTimestamps(function () use ($lockedProduct) {
                $lockedProduct->save();
            });

            $this->outbound_clicks_count = $lockedProduct->outbound_clicks_count;
        });
    }

    public function getEmbedUrl()
    {
        $videoUrl = $this->video_url;

        if (! $videoUrl) {
            return null;
        }

        // Handle JSON encoded video_url
        if (Str::startsWith($videoUrl, ['{', '"'])) {
            try {
                // If it starts with a quote, it might be double-encoded JSON
                if (Str::startsWith($videoUrl, '"')) {
                    $videoUrl = json_decode($videoUrl);
                }

                $decoded = is_string($videoUrl) ? json_decode($videoUrl, true) : $videoUrl;

                if (is_array($decoded) && isset($decoded['embed_url'])) {
                    $videoUrl = $decoded['embed_url'];
                } elseif (is_array($decoded) && isset($decoded['url'])) {
                    $videoUrl = $decoded['url'];
                }
            } catch (\Exception $e) {
                // Fallback to original string if decoding fails
            }
        }

        if (str_contains($videoUrl, 'youtube.com') || str_contains($videoUrl, 'youtu.be')) {
            $videoId = '';
            if (preg_match('/(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:[^\/\n\s]+\/\S+\/|(?:v|e(?:mbed)?)\/|\S*?[?&]v=)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $videoUrl, $matches)) {
                $videoId = $matches[1];
            }

            return 'https://www.youtube.com/embed/'.$videoId;
        }

        if (str_contains($videoUrl, 'vimeo.com')) {
            $videoId = '';
            if (preg_match('/(?:https?:\/\/)?(?:www\.)?vimeo\.com\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|album\/(\d+)\/video\/|)(\d+)/', $videoUrl, $matches)) {
                $videoId = $matches[3];
            }

            return 'https://player.vimeo.com/video/'.$videoId;
        }

        return $videoUrl; // Return as is if already a valid URL or not recognized
    }

    public function getVideoId()
    {
        $videoUrl = $this->getEmbedUrl();

        if (! $videoUrl) {
            return null;
        }

        if (str_contains($videoUrl, 'youtube.com') || str_contains($videoUrl, 'youtu.be') || str_contains($videoUrl, 'youtube.com/embed/')) {
            if (preg_match('/(?:https?:\/\/)?(?:www\.)?(?:youtube\.com\/(?:[^\/\n\s]+\/\S+\/|(?:v|e(?:mbed)?)\/|\S*?[?&]v=)|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/', $videoUrl, $matches)) {
                return $matches[1];
            }
        }

        if (str_contains($videoUrl, 'vimeo.com') || str_contains($videoUrl, 'player.vimeo.com/video/')) {
            if (preg_match('/(?:https?:\/\/)?(?:www\.)?(?:vimeo\.com|player\.vimeo\.com\/video)\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|album\/(\d+)\/video\/|)(\d+)/', $videoUrl, $matches)) {
                return $matches[3];
            }
        }

        return null;
    }

    public function getPricingModelDescriptionAttribute(): ?string
    {
        $pricingCategories = $this->categories->filter(function ($category) {
            return $category->types->contains('name', 'Pricing');
        });

        if ($pricingCategories->isNotEmpty()) {
            return $pricingCategories->pluck('name')->implode(', ');
        }

        return null;
    }

    public function toSitemapTag(): Url|string|array
    {
        if (! $this->slug || ! $this->approved) {
            return [];
        }

        $url = route('products.show', $this->slug);
        $tag = Url::create($url)
            ->setLastModificationDate(Carbon::parse($this->updated_at))
            ->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
            ->setPriority(0.8);

        foreach ($this->seoImageObjects() as $image) {
            $tag->addImage(
                $image['url'],
                $image['caption'],
                '',
                $image['title']
            );
        }

        return $tag;
    }

    public function seoImageObjects(): array
    {
        $images = [];

        if ($this->logo_url) {
            $images[] = [
                'url' => $this->logo_url,
                'caption' => ProductMediaSeo::productMediaAltText($this, 'logo'),
                'title' => $this->name.' logo',
            ];
        }

        foreach ($this->media as $index => $media) {
            $url = $media->medium_url ?: $media->url;
            if (! $url) {
                continue;
            }

            $images[] = [
                'url' => $url,
                'caption' => $media->alt_text ?: ProductMediaSeo::productMediaAltText($this, $media->type === 'screenshot' ? 'screenshot' : 'image', $index + 1),
                'title' => $this->name.' '.($media->type === 'screenshot' ? 'screenshot' : 'image'),
            ];
        }

        return collect($images)
            ->unique('url')
            ->values()
            ->all();
    }

    public function seoImageUrls(): array
    {
        return array_values(array_map(
            static fn (array $image): string => $image['url'],
            $this->seoImageObjects()
        ));
    }

    public function scopeReadyForScheduledPublication(Builder $query): Builder
    {
        return $query->where('approved', true)
            ->where('is_published', false)
            ->whereNotNull('published_at')
            ->where(function (Builder $query) {
                $query->where('submission_type', '!=', 'badge')
                    ->orWhere('badge_verified', true);
            });
    }

    /**
     * Scope to get only approved and published products
     */
    public function scopeApprovedAndPublished(Builder $query): Builder
    {
        return $query->where('approved', true)
            ->where('is_published', true);
    }

    /**
     * Scope to get products by week
     */
    public function scopeByWeek(Builder $query, Carbon $startOfWeek, Carbon $endOfWeek): Builder
    {
        return $query->effectivePublishedBetween($startOfWeek, $endOfWeek);
    }

    /**
     * Filter by the public launch timestamp without wrapping indexed columns in SQL functions.
     */
    public function scopeEffectivePublishedBetween(Builder $query, Carbon $start, Carbon $end): Builder
    {
        return $query->where(function (Builder $dateQuery) use ($start, $end) {
            $dateQuery->whereBetween('published_at', [$start, $end])
                ->orWhere(function (Builder $fallbackQuery) use ($start, $end) {
                    $fallbackQuery->whereNull('published_at')
                        ->whereBetween('created_at', [$start, $end]);
                });
        });
    }

    /**
     * Scope to get promoted products only
     */
    public function scopePromoted(Builder $query): Builder
    {
        return $query->where('is_promoted', true)
            ->whereNotNull('promoted_position')
            ->orderBy('promoted_position', 'asc');
    }

    /**
     * Scope to get non-promoted products
     */
    public function scopeNonPromoted(Builder $query): Builder
    {
        return $query->where('is_promoted', false);
    }
}
