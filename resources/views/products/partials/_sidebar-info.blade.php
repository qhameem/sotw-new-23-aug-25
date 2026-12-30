@php
    $sidebarSnippets = \App\Models\CodeSnippet::where('location', 'sidebar')->get();
    $pricing = \App\Support\WeeklyDiscovery::facets($product)['pricing'];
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
    @if($pricing || $product->published_at || !$isAdminSubmittedProduct)
        <dl class="product-details-list">
            @if($pricing)
                <div>
                    <dt>Pricing</dt>
                    <dd>
                        @foreach($pricing as $plan)
                            <span class="product-plan">{{ $plan }}</span>
                        @endforeach
                    </dd>
                </div>
            @endif
            @if($product->published_at)
                <div>
                    <dt>Launched</dt>
                    <dd>
                        <time datetime="{{ $product->published_at->toDateString() }}">
                            {{ $product->published_at->format('M j, Y') }}
                        </time>
                    </dd>
                </div>
            @endif
            @unless($isAdminSubmittedProduct)
                @php
                    $submitter = $product->user;
                    $initials = str($submitter->name)->squish()->explode(' ')->take(2)
                        ->map(fn ($word) => mb_substr($word, 0, 1))->implode('');
                @endphp
                <div class="product-submitter">
                    <dt>Submitted by</dt>
                    <dd>
                        <span class="product-submitter-avatar" aria-hidden="true">
                            {{ mb_strtoupper($initials) }}
                            <img src="{{ $submitter->google_avatar ?: str_replace('?d=mp', '?d=blank', $submitter->avatar()) }}"
                                alt="" width="26" height="26" onerror="this.hidden = true">
                        </span>
                        <span>{{ $submitter->name }}</span>
                    </dd>
                </div>
            @endunless
        </dl>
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
