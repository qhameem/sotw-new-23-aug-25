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
    data-facets="{{ json_encode($facets) }}"
    data-track-impression="true" data-impression-surface="{{ $impressionSurface }}"
    itemscope itemtype="https://schema.org/SoftwareApplication">
    <span class="weekly-rank">{{ $itemNumber }}</span>
    @if($productLogo)
        <img class="weekly-logo" src="{{ $productLogo }}" alt="{{ $product->name }} logo" width="46" height="46"
            loading="{{ \App\Support\ProductLogo::loading($loopIndex) }}" fetchpriority="{{ \App\Support\ProductLogo::fetchPriority($loopIndex) }}" decoding="async" itemprop="image">
    @else
        <span class="weekly-logo">{{ \App\Support\ProductLogo::initial($product) }}</span>
    @endif
    <div class="weekly-info">
        <h3>
            <a href="{{ $productShowUrl }}" data-product-detail-link wire:navigate.hover title="{{ $product->name }}" itemprop="name">{{ $product->name }}</a>
            @if($isPromoted)<small>Promoted</small>@endif
        </h3>
        <p itemprop="description">{{ $product->tagline }}</p>
        <small class="weekly-mobile">{{ implode(' · ', array_filter([$primary, $priceLabel])) }}</small>
    </div>
    <span class="weekly-category" title="{{ $primary }}">{{ $primary }}</span>
    <span class="weekly-price" @if($price) data-price="{{ $priceKey }}" @endif>{{ $priceLabel }}</span>
    <div class="weekly-clicks">
        <span aria-hidden="true">{{ $clicksCount === 0 ? '–' : number_format($clicksCount) }}</span>
        <span class="sr-only">{{ number_format($clicksCount) }} {{ Str::plural('click', $clicksCount) }}</span>
        @if($changes->has($product->id))
            @include('partials.weekly-change', ['change' => $changes->get($product->id)])
        @endif
    </div>
    <div class="weekly-actions">
        @include('partials.product-visit-link', ['visitSurface' => $isPromoted ? 'promoted_listing_card' : 'product_list'])
    </div>
</article>
