<a href="{{ route('products.click', ['product' => $product->slug, 'surface' => 'product_list']) }}"
    target="_blank" rel="{{ \App\Support\OutboundLink::rel($product->link, 'product_link') }}" @click.stop
    class="product-visit-link {{ $isWeeklyListing ? 'weekly-visit' : 'ml-2 p-1 opacity-0 group-hover:opacity-100 transition-all duration-200 rounded-full text-gray-600 hover:text-rose-500 hover:bg-rose-50' }}"
    aria-label="Visit {{ $product->name }} website (opens in new tab)">
    <svg xmlns="http://www.w3.org/2000/svg" width="{{ $isWeeklyListing ? 19 : 14 }}" height="{{ $isWeeklyListing ? 19 : 14 }}" fill="none" viewBox="0 0 24 24"
        stroke="currentColor" stroke-width="{{ $isWeeklyListing ? 1.7 : 2.5 }}">
        <path stroke-linecap="round" stroke-linejoin="round"
            d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
    </svg>
    <span class="product-visit-tooltip" aria-hidden="true">Visit website</span>
</a>
