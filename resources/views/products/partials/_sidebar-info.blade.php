@php
    $sidebarSnippets = \App\Models\CodeSnippet::where('location', 'sidebar')->get();
    $page = \Illuminate\Support\Facades\Route::currentRouteName();
    $isAdminSubmittedProduct = $product->user->hasRole('admin');
    $showAdminClaimPrompt = $isAdminSubmittedProduct && !(Auth::check() && Auth::user()->hasRole('admin'));
@endphp
<div class="product-facts">
    <div class="sidebar-snippets-container w-full overflow-x-auto">
        @foreach ($sidebarSnippets as $snippet)
            @if ($snippet->shouldRenderFor(request()))
                {!! html_entity_decode($snippet->code) !!}
            @endif
        @endforeach
    </div>
    @unless($isAdminSubmittedProduct)
        <div>
            <h3 class="text-xs text-gray-500 mb-2">Submitted by</h3>
            <div class="flex items-center gap-2">
                <img src="{{ $product->user->avatar() }}" alt="{{ $product->user->name }}"
                    class="size-6 rounded-full border border-gray-100">
                <div class="site-body-text text-gray-800 text-sm font-medium">
                    {{ $product->user->name }}
                </div>
            </div>
        </div>
    @endunless

    @php($pricing = \App\Support\WeeklyDiscovery::facets($product)['pricing'])
    @if($pricing)
        <div>
            <h3>Pricing</h3>
            <p>{{ implode(' · ', $pricing) }}</p>
        </div>
    @endif

    @if($product->published_at)
        <div>
            <h3 class="text-xs text-gray-500 mb-2">Launched</h3>
            <time datetime="{{ $product->published_at->toDateString() }}" class="site-body-text text-sm font-medium text-gray-800">
                {{ $product->published_at->format('F j, Y') }}
            </time>
        </div>
    @endif

    @if($showAdminClaimPrompt)
        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4">
            <h3 class="text-xs text-gray-500 mb-2">Ownership</h3>
            <p class="text-sm text-gray-700">
                If this is your product, contact us and we can help transfer it to you.
            </p>
            <button type="button"
                @click="$dispatch('open-modal', { name: 'admin-product-claim-modal' })"
                class="mt-2 inline-flex items-center text-sm font-medium text-primary-600 hover:underline">
                Claim this product
            </button>
        </div>
    @elseif(($canClaimProduct ?? false) && Auth::check())
        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4">
            <h3 class="text-xs text-gray-500 mb-2">Ownership</h3>

            @if(($currentUserClaim?->status ?? null) === \App\Models\ProductClaim::STATUS_PENDING)
                <p class="text-sm text-gray-700">
                    Your claim is pending admin review.
                </p>
                <a href="{{ route('products.claim.create', $product) }}" class="inline-flex items-center text-sm font-medium text-primary-600 hover:underline mt-2">
                    Manage claim
                </a>
            @elseif(Auth::user()->hasVerifiedEmail())
                <p class="text-sm text-gray-700">
                    If you own this product, you can submit a claim and the admin can assign it to you after review.
                </p>
                <a href="{{ route('products.claim.create', $product) }}" class="inline-flex items-center text-sm font-medium text-primary-600 hover:underline mt-2">
                    Claim this product
                </a>
            @else
                <p class="text-sm text-gray-700">
                    Verify your email first to submit a product claim.
                </p>
            @endif
        </div>
    @endif

</div>
