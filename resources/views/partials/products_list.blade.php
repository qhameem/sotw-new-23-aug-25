@php use App\Support\ProductLogo; @endphp
<div class="weekly-rows" role="region" aria-label="Products" @if(request()->routeIs('home', 'products.byWeek')) id="weekly-results" @endif>
    @php
        $groupProductsByPublication = request()->routeIs('categories.show*', 'use-cases.show*', 'best-for.show*', 'platforms.show*', 'software-groups.show', 'software-groups.page');
        $productHeadingTag = $groupProductsByPublication || request()->routeIs('home', 'products.byWeek') ? 'h3' : 'h2';
        $finalProductList = ProductLogo::productListItems($regularProducts ?? collect(), $promotedProducts ?? collect());
        $shouldDisplayAd = isset($belowProductListingAd) && $belowProductListingAd && isset($belowProductListingAdPosition);
        $adDisplayed = false;
        $productCountForAd = count($finalProductList); // Count of products to display for ad logic
        $regularProductsList = $regularProducts ?? collect();
        $showProductEngagement = $showProductEngagement ?? true;
        $isPaginator = $regularProductsList instanceof \Illuminate\Pagination\LengthAwarePaginator;
        $organicRank = $isPaginator ? (($regularProductsList->currentPage() - 1) * $regularProductsList->perPage()) : 0;
        $schemaPositionOffset = $organicRank;
        $lastPublishedGroup = null;
        $weekly = request()->routeIs('home', 'products.byWeek');
        $signupPlacement = match (true) {
            request()->routeIs('home') => 'home_top',
            request()->routeIs('products.byWeek') => 'weekly_list',
            request()->routeIs('products.catalog') => 'catalog_list',
            request()->routeIs('categories.show*', 'topics.category') => 'category_list',
            default => null,
        };
        $changes = $weekly ? \App\Support\WeeklyDiscovery::changes(collect($finalProductList)->pluck('id')) : collect();
        if (!$weekly) {
            (new Illuminate\Database\Eloquent\Collection($finalProductList))->loadMissing('categories.types');
        }
    @endphp

    @if($productCountForAd > 0)
        <script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'ItemList',
    'itemListElement' => collect($finalProductList)->values()->map(function ($product, $index) use ($schemaPositionOffset) {
        return [
            '@type' => 'ListItem',
            'position' => $schemaPositionOffset + $index + 1,
            'url' => route('products.show', $product->slug),
        ];
    }),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}
        </script>
    @endif

    @if($productCountForAd === 0 && $shouldDisplayAd)
        @include('partials.render_ad_block', ['ad' => $belowProductListingAd, 'zoneSlug' => 'below-product-listing'])
        @php $adDisplayed = true; @endphp
    @endif

    @forelse($finalProductList as $loopIndexActual => $product)
        @php
            // $loopIndex is now 1-based for ad logic, based on visible product sequence
            $loopIndex = $loop->iteration;
            $productLogo = ProductLogo::url($product);
            $productShowUrl = route('products.show', $product->slug);
            $isPromoted = $product->is_promoted ?? false; // Ensure $isPromoted is defined
            $facets = \App\Support\WeeklyDiscovery::facets($product);
            $clicksCount = $weekly
                ? (int) ($product->weekStats->first()?->outbound_clicks ?? 0)
                : max(0, (int) ($product->outbound_clicks_count ?? 0));
            $itemNumber = null;
            if (!$isPromoted) {
                $organicRank++;
                $itemNumber = $organicRank;
            }
            $impressionSurface = match (true) {
                request()->routeIs('home') => 'home_list',
                request()->routeIs('products.byWeek') => 'week_list',
                request()->routeIs('products.byDate') => 'date_list',
                request()->routeIs('products.byMonth') => 'month_list',
                request()->routeIs('products.byYear') => 'year_list',
                request()->routeIs('categories.show*', 'use-cases.show*', 'best-for.show*', 'platforms.show*', 'software-groups.show', 'software-groups.page') => 'category_list',
                request()->routeIs('pseo.builtWith') => 'built_with_list',
                default => 'product_list',
            };
            $publicationDate = ($showPublicationDate ?? false) ? ($product->published_at ?? $product->created_at) : null;
            $publishedGroup = null;
            if ($groupProductsByPublication) {
                $publishedDate = ($product->published_at ?? $product->created_at)->copy();
                $publishedGroup = match (true) {
                    $publishedDate->gte(now()->startOfWeek()) => 'Published this week',
                    $publishedDate->gte(now()->startOfMonth()) => 'Published this month',
                    $publishedDate->gte(now()->startOfYear()) => 'Published this year',
                    default => 'Published earlier',
                };
            }
        @endphp
        @if($publishedGroup && $publishedGroup !== $lastPublishedGroup)
            <div class="border-b border-gray-100 py-2.5">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $publishedGroup }}</h2>
            </div>
            @php $lastPublishedGroup = $publishedGroup; @endphp
        @endif
        @include('partials.weekly-row')

        @if($signupPlacement && $itemNumber === $schemaPositionOffset + 5)
            @include('partials._newsletter-signup-form', ['placement' => $signupPlacement])
        @endif

        @if($shouldDisplayAd && !$adDisplayed && $belowProductListingAdPosition == $loopIndex)
            @include('partials.render_ad_block', ['ad' => $belowProductListingAd, 'zoneSlug' => 'below-product-listing'])
            @php $adDisplayed = true; @endphp
        @endif
    @empty
        {{-- This case is handled by the check before the loop if products are empty --}}
        @if(!$adDisplayed && $productCountForAd === 0) {{-- Check if ad was displayed when list was empty --}}
            <div class="text-gray-400 text-center py-12">No products found.</div>
        @endif
    @endforelse

    @if($shouldDisplayAd && !$adDisplayed && $productCountForAd > 0)
        {{-- Display ad after the last product if N was too large or not met by loop --}}
        @include('partials.render_ad_block', ['ad' => $belowProductListingAd, 'zoneSlug' => 'below-product-listing'])
        @php $adDisplayed = true; @endphp
    @endif

    @if (!empty($categoryPagination))
        <nav class="mt-6 flex items-center justify-between gap-4 border-t border-gray-100 pt-4" aria-label="Category pagination">
            <div class="text-sm text-gray-500">
                Page {{ $categoryPagination['current_page'] }} of {{ $categoryPagination['last_page'] }}
            </div>
            <div class="flex items-center gap-3">
                @if(!empty($categoryPagination['previous_url']))
                    <a href="{{ $categoryPagination['previous_url'] }}" rel="prev" class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                        Previous
                    </a>
                @endif
                @if(!empty($categoryPagination['next_url']))
                    <a href="{{ $categoryPagination['next_url'] }}" rel="next" class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50">
                        Next
                    </a>
                @endif
            </div>
        </nav>
    @elseif ($regularProductsList instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="mt-4">
            {{ $regularProductsList->links($paginationView ?? null) }}
        </div>
    @endif
</div>
