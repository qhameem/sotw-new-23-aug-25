@php
    $mainContentMaxWidth = 'max-w-7xl';
@endphp
@extends('layouts.app')

@section('title', $title)
@section('meta_description', $metaDescription)
@section('robots', !empty($shouldNoindex) ? 'noindex, follow' : 'index, follow, max-image-preview:large')
@section('hide_desktop_page_header', '1')
@section('header-title', '')

@section('canonical')
    <link rel="canonical" href="{{ \App\Support\ComparisonUrl::forSlugs($productA->slug, $productB->slug) }}" />
@endsection

@section('content')
    @php
        $breadcrumbSchema = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Home',
                    'item' => url('/'),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => $productA->name,
                    'item' => route('products.show', $productA->slug),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 3,
                    'name' => 'vs ' . $productB->name,
                    'item' => \App\Support\ComparisonUrl::forSlugs($productA->slug, $productB->slug),
                ],
            ],
        ];
    @endphp
    <div class="py-4">
        @php
            $breadcrumbs = [
                ['label' => $productA->name, 'link' => route('products.show', $productA->slug)],
                ['label' => 'vs ' . $productB->name],
            ];
        @endphp
        <x-breadcrumbs :items="$breadcrumbs" />
    </div>

    <script type="application/ld+json">
        {!! json_encode($breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) !!}
    </script>

    <div class="bg-white rounded-lg py-6 md:py-8">
        <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-6">{{ $title }}</h1>
        @if(!empty($pairMatchSummary))
            <div class="mb-6 p-3 rounded-lg border border-gray-100 bg-gray-50">
                <p class="text-xs text-gray-500">{{ $pairMatchSummary }}</p>
            </div>
        @endif

        <section class="mb-8" aria-labelledby="comparison-details">
            <h2 id="comparison-details" class="text-lg font-semibold mb-3">Compare features, pricing and fit</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm border-collapse">
                    <caption class="sr-only">Listed product details for {{ $productA->name }} and {{ $productB->name }}</caption>
                    <thead><tr>
                        <th scope="col" class="p-3 text-left border-b">Detail</th>
                        <th scope="col" class="p-3 text-left border-b">{{ $productA->name }}</th>
                        <th scope="col" class="p-3 text-left border-b">{{ $productB->name }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach(['summary' => 'Overview', 'features' => 'Listed features', 'audience' => 'Best suited to', 'limitations' => 'Limitations and fit', 'pricing_model' => 'Pricing model', 'price' => 'Listed price', 'platforms' => 'Platforms'] as $key => $label)
                            <tr>
                                <th scope="row" class="p-3 text-left align-top border-b">{{ $label }}</th>
                                @foreach($comparisonProfiles as $profile)
                                    <td class="p-3 align-top border-b">
                                        @if(is_array($profile[$key]) && $profile[$key] !== [])
                                            <ul class="list-disc pl-4 space-y-1">
                                                @foreach($profile[$key] as $item)<li>{{ $item }}</li>@endforeach
                                            </ul>
                                        @else
                                            {{ is_string($profile[$key]) && $profile[$key] !== '' ? $profile[$key] : 'Not listed' }}
                                        @endif
                                        @if($key === 'price' && $profile['pricing_url'])
                                            <a href="{{ $profile['pricing_url'] }}" rel="nofollow noopener" class="block mt-1 text-primary-600 underline">Check current pricing</a>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            @foreach([$productA, $productB] as $p)
                @php
                    $pricingCat = null;
                    $softCats = collect();
                    foreach ($p->categories as $cat) {
                        $typeNames = $cat->types->pluck('name');
                        if ($typeNames->contains('Pricing') && !$pricingCat) {
                            $pricingCat = $cat;
                        }
                        if ($typeNames->contains('Software') || $typeNames->contains('Software Categories')) {
                            $softCats->push($cat);
                        }
                    }
                    $softCats = $softCats->take(2);
                @endphp
                <div class="border border-gray-200 rounded-xl p-5 hover:shadow-md transition-shadow">
                    <div class="flex items-center gap-3 mb-4">
                        <img src="{{ $p->logo_url }}" alt="{{ $p->name }}" class="w-14 h-14 rounded-xl object-cover border border-gray-100 flex-shrink-0">
                        <div>
                            <a href="{{ route('products.show', $p->slug) }}" wire:navigate.hover class="text-lg font-bold text-gray-900 hover:text-primary-600">
                                {{ $p->name }}
                            </a>
                            <p class="text-[13px] text-gray-500">{{ $p->tagline }}</p>
                        </div>
                    </div>

                    <div class="space-y-3 text-sm">
                        
                        <div class="flex justify-between items-center border-b border-gray-50 pb-2">
                            <span class="text-gray-500 text-xs">Pricing</span>
                            @if($pricingCat)
                                <a href="{{ route('pseo.pricing', $pricingCat->slug) }}" class="text-xs font-medium text-green-700 bg-green-50 border border-green-200 px-2 py-0.5 rounded-full hover:underline">
                                    {{ $pricingCat->name }}
                                </a>
                            @else
                                <span class="text-xs text-gray-400">&mdash;</span>
                            @endif
                        </div>

                        
                        <div class="flex justify-between items-center border-b border-gray-50 pb-2">
                            <span class="text-gray-500 text-xs">Community votes</span>
                            <span class="text-xs font-bold text-gray-800">{{ number_format($p->votes_count) }}</span>
                        </div>

                        
                        @if($p->techStacks->isNotEmpty())
                            <div class="flex justify-between items-start border-b border-gray-50 pb-2">
                                <span class="text-gray-500 text-xs flex-shrink-0">Built with</span>
                                <div class="flex flex-wrap gap-1 justify-end">
                                    @foreach($p->techStacks->take(3) as $stack)
                                        <a href="{{ route('pseo.builtWith', $stack->slug) }}" class="text-xs text-gray-600 bg-gray-100 px-1.5 py-0.5 rounded hover:bg-gray-200">
                                            {{ $stack->name }}
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        
                        @if($softCats->isNotEmpty())
                            <div class="flex justify-between items-start pb-1">
                                <span class="text-gray-500 text-xs flex-shrink-0">Category</span>
                                <div class="flex flex-wrap gap-1 justify-end">
                                    @foreach($softCats as $cat)
                                        <a href="{{ $cat->publicUrl() }}" class="text-xs text-gray-600 hover:underline">
                                            {{ $cat->name }}
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="mt-4 flex gap-2">
                        <a href="{{ route('products.show', $p->slug) }}" wire:navigate.hover class="flex-1 text-center text-xs font-medium text-white px-3 py-1.5 rounded-lg hover:opacity-90 transition-opacity" style="background-color: var(--color-primary-500, #6366f1);">
                            View {{ $p->name }}
                        </a>
                        <a href="{{ route('pseo.alternatives', $p->slug) }}" class="flex-1 text-center text-xs font-medium border border-gray-200 text-gray-600 px-3 py-1.5 rounded-lg hover:bg-gray-50 transition-colors">
                            Alternatives
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endsection

@section('right_sidebar_content')
    <div class="hidden md:block space-y-4">
        <div class="bg-gray-50 rounded-xl p-4 border border-gray-100">
            <h3 class="text-sm font-semibold text-gray-700 mb-3">Explore more</h3>
            <a href="{{ route('pseo.alternatives', $productA->slug) }}" class="block text-xs text-primary-600 hover:underline mb-2">
                Alternatives to {{ $productA->name }} &rarr;
            </a>
            <a href="{{ route('pseo.alternatives', $productB->slug) }}" class="block text-xs text-primary-600 hover:underline">
                Alternatives to {{ $productB->name }} &rarr;
            </a>
        </div>
    </div>
@endsection
