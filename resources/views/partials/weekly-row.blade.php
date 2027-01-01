@php
    $primary = $facets['category'][0] ?? null;
    $price = $facets['pricing'][0] ?? null;
    $priceKey = $price === null ? null : strtolower($price);
    $priceLabel = match ($priceKey) {
        null => null,
        'free', 'open source' => 'Free',
        'freemium' => 'Freemium',
        default => 'Paid',
    };
@endphp
<article class="weekly-row" data-rank="{{ $itemNumber }}"
    data-product-id="{{ $product->id }}" data-slug="{{ $product->slug }}"
    @if($weekly) data-facets="{{ json_encode($facets) }}" @endif
    data-track-impression="true" data-impression-surface="{{ $impressionSurface }}"
    itemscope itemtype="https://schema.org/SoftwareApplication">
    <meta itemprop="applicationCategory" content="{{ $product->application_category ?? 'BusinessApplication' }}">
    <meta itemprop="operatingSystem" content="{{ $product->operating_system ?? 'Web' }}">
    <span class="weekly-rank">{{ $itemNumber }}</span>
    @if($productLogo)
        <img class="weekly-logo" src="{{ $productLogo }}" alt="{{ $product->name }} logo" width="46" height="46"
            loading="{{ \App\Support\ProductLogo::loading($loopIndex) }}" fetchpriority="{{ \App\Support\ProductLogo::fetchPriority($loopIndex) }}" decoding="async" itemprop="image">
    @else
        <span class="weekly-logo">{{ \App\Support\ProductLogo::initial($product) }}</span>
    @endif
    <div class="weekly-info">
        <{{ $productHeadingTag }}>
            <a href="{{ $productShowUrl }}" data-product-detail-link wire:navigate.hover title="{{ $product->name }}"><span itemprop="name">{{ $product->name }}</span></a>
            @if($isPromoted)<small>Promoted</small>@endif
        </{{ $productHeadingTag }}>
        <p itemprop="description">{{ $product->tagline }}</p>
        @if($publicationDate)
            <time class="text-xs text-gray-500" datetime="{{ $publicationDate->toDateString() }}">{{ $publicationDate->format('M j, Y') }}</time>
        @endif
        @if(!$weekly && $showProductEngagement && !$isPromoted)
            <div class="directory-vote">
                @include('partials.product-upvote-button', ['preferMomentumLabels' => $groupProductsByPublication])
            </div>
        @endif
        <small class="weekly-mobile">{{ implode(' · ', array_filter([$primary, $priceLabel])) }}</small>
    </div>
    @if(!$weekly && $primary && ($primaryCategory = $product->categories->firstWhere('name', $primary)))
        <a class="weekly-category relative hover:underline" href="{{ $primaryCategory->publicUrl() }}" wire:navigate.hover>{{ $primary }}</a>
    @else
        <span class="weekly-category" title="{{ $primary }}">{{ $primary }}</span>
    @endif
    <span class="weekly-price" @if($price) data-price="{{ $priceKey }}" @endif>{{ $priceLabel }}</span>
    <div class="weekly-clicks">
        <span aria-hidden="true">{{ $clicksCount === 0 ? '–' : number_format($clicksCount) }}</span>
        <span class="sr-only">{{ number_format($clicksCount) }} {{ Str::plural('click', $clicksCount) }}</span>
        @if($changes->has($product->id))
            @include('partials.weekly-change', ['change' => $changes->get($product->id)])
        @endif
    </div>
    <div class="weekly-actions">
        @include('partials.product-visit-link', ['isWeeklyListing' => true, 'visitSurface' => $isPromoted ? 'promoted_listing_card' : 'product_list'])
    </div>
</article>
