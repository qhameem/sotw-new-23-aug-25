<a href="{{ route('products.click', ['product' => $product->slug, 'surface' => 'product_list']) }}"
    target="_blank" rel="{{ \App\Support\OutboundLink::rel($product->link, 'product_link') }}" @click.stop
    class="product-visit-link {{ $isWeeklyListing ? 'weekly-visit' : 'ml-2' }}"
    aria-label="Visit {{ $product->name }} website (opens in new tab)">
    <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
        <path d="M2 15.5 10 7.5 6 3.5 22 2 20.5 18 16.5 14 8.5 22Z" stroke="var(--visit-edge)" stroke-width=".65" stroke-linejoin="round"/>
    </svg>
    <span class="product-action-tooltip" aria-hidden="true">Visit website</span>
</a>
