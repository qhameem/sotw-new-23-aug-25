@extends('layouts.submission')

@section('header-title')
    <div class="flex gap-4 justify-between items-center">
        <h1 class="text-xl font-semibold text-gray-700 py-[1px]">
            @if(isset($product))
                <span class="inline-flex items-center gap-3">
                    <span class="font-medium text-gray-500">Edit</span>
                    @if(!empty($displayData['logo_url'] ?? $product->logo_url))
                        <img
                            src="{{ $displayData['logo_url'] ?? $product->logo_url }}"
                            alt="{{ $displayData['name'] ?? $product->name }} logo"
                            class="h-7 w-7 rounded-md border border-slate-200 object-cover"
                        >
                    @endif
                    <span>{{ $displayData['name'] ?? $product->name }}</span>
                </span>
            @else
                Add Your Product
            @endif
        </h1>
    </div>
@endsection


@section('content')
    <div class="relative flex-1 flex flex-col h-full">
        @unless(isset($product))
            <x-submission-policy collapsible />
        @endunless
        @guest
            <div class="mt-10 inset-0 bg-white bg-opacity-75 z-10 flex items-center justify-center">
                <div class="text-center p-8 bg-white border rounded-lg shadow-md">
                    <h2 class="text-lg font-semibold text-gray-800 mb-2">Please log in to add your product</h2>
                    <p class="text-gray-600 mb-4 text-sm tracking-tight">Sign in to submit and manage your product. Review the launch conditions above before creating an account.</p>
                    <button @click.prevent="$dispatch('open-login-modal')"
                        class="bg-primary-500 text-white font-semibold text-sm hover:bg-primary-60 transition-colors duration-200 py-1 px-4 rounded-md hover:opacity-90">
                        Log in or Sign up &rarr;
                    </button>
                </div>
            </div>
        @endguest
            <div class="w-full flex-1 flex flex-col h-full @guest blur-sm pointer-events-none @endguest">
                @if(isset($product))
                    <div class="mb-4 p-3 rounded-md bg-blue-50 border border-blue-300 text-blue-700 text-sm">
                        <strong>Note:</strong> Product Name, URL, and Slug cannot be changed through this form. To request
                        changes to these fields, please contact support (support system to be implemented).
                    </div>
                @endif

                @if(isset($product) && $product->approved && $product->has_pending_edits)
                    <div class="mb-4 p-3 rounded-md bg-yellow-50 border border-yellow-400 text-yellow-800 text-sm">
                        <strong>Pending Review:</strong> You have submitted edits for this product that are currently awaiting
                        administrator approval. The changes you make below will update your pending proposal. The live product
                        will not change until an admin approves your edits.
                    </div>
                @endif

                @if($errors->any())
                    <div class="bg-red-100 text-red-800 p-2 rounded mb-4">
                        <ul>
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if(session('error'))
                    <div class="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                        {{ session('error') }}
                    </div>
                @endif

                <!-- Simplified Container: Direct flex child, full height/width -->
                <div id="product-submit-app" data-launch-calendar="{{ json_encode(\App\Services\LaunchCapacity::calendar()) }}" class="w-full flex-1 flex flex-col h-full" x-ignore
                    data-display-data="{{ json_encode($displayData ?? []) }}"
                    data-submission-drafts="{{ json_encode($submissionDrafts ?? []) }}"
                    data-active-draft-id="{{ $activeDraftId ?? '' }}"
                    data-can-save-drafts="{{ Auth::check() ? 'true' : 'false' }}"
                    data-draft-autosave-url="{{ route('product-submission-drafts.store') }}"
                    data-submission-bg-url="{{ $submissionBgUrl }}"
                    data-premium-launch-price-cents="{{ $premiumLaunchPriceCents ?? \App\Support\PremiumLaunchPricing::cents() }}"
                    data-free-launch-queue-months="{{ $freeLaunchQueueMonths ?? \App\Support\FreeLaunchQueueSettings::months() }}"
                    data-product-publish-time="{{ \App\Support\ProductPublishSchedule::getPublishTime() }}"
                    data-is-admin="{{ (Auth::check() && Auth::user()->hasRole('admin')) ? 'true' : 'false' }}"
                    data-admin-sandbox-enabled="{{ ($adminSandboxEnabled ?? true) ? 'true' : 'false' }}"
                    @isset($curatedSubmission)
                        data-curated-submission="{{ $curatedSubmission ? 'true' : 'false' }}"
                    @endisset
                    data-regular-categories="{{ json_encode($regularCategories ?? []) }}"
                    data-best-for-categories="{{ json_encode($bestForCategories ?? []) }}"
                    data-use-case-categories="{{ json_encode(($useCaseCategories ?? collect())->toArray()) }}"
                    data-pricing-categories="{{ json_encode($pricingCategories->toArray() ?? []) }}"
                    data-platform-categories="{{ json_encode($platformCategories->toArray() ?? []) }}"
                    data-selected-use-case-categories="{{ json_encode($selectedUseCaseCategories ?? []) }}"
                    data-selected-best-for-categories="{{ json_encode($selectedBestForCategories ?? []) }}"
                    data-selected-platform-categories="{{ json_encode($selectedPlatformCategories ?? []) }}"></div>
            </div>
        </div>
@endsection
