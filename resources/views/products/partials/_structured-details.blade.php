@php($detailRows = app(\App\Services\ProductDetailData::class)->rows($product, $bestForCategories, $platformCategories, $useCaseCategories))
<x-products.detail-section id="details" title="Details" tone="violet">
    <dl class="product-rows">
        @foreach($detailRows as $label => $items)
            @php($showPricingLink = $label === 'Pricing' && $product->pricing_page_url)
            @if($items->isNotEmpty() || $showPricingLink)
                <div class="product-detail-row">
                    <dt class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <span>{{ $label }}</span>
                        @if($showPricingLink)
                            <a href="{{ $product->pricing_page_url }}" target="_blank" rel="{{ \App\Support\OutboundLink::rel($product->pricing_page_url, 'pricing_page') }}" class="text-xs font-normal">
                                <span class="underline">View {{ $product->name }} pricing</span>
                                <svg aria-hidden="true" class="inline-block h-3 w-3 align-text-bottom" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 17 17 7M7 7h10v10" />
                                </svg>
                            </a>
                        @endif
                    </dt>
                    <dd class="flex flex-wrap gap-2">
                        @foreach($items as $item)
                            @if($item['url'])
                                <a href="{{ $item['url'] }}" class="product-chip">{{ $item['label'] }}</a>
                            @else
                                <span class="product-chip">{{ $item['label'] }}</span>
                            @endif
                        @endforeach
                    </dd>
                </div>
            @endif
        @endforeach
        @if($product->published_at)
            <div class="product-detail-row"><dt>Launched</dt><dd><time datetime="{{ $product->published_at->toAtomString() }}">{{ $product->published_at->format('F j, Y') }}</time></dd></div>
        @endif
        @if($product->updated_at)
            <div class="product-detail-row"><dt>Last updated</dt><dd><time datetime="{{ $product->updated_at->toAtomString() }}">{{ $product->updated_at->format('F j, Y') }}</time></dd></div>
        @endif
    </dl>
</x-products.detail-section>
