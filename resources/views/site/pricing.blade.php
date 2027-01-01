@extends('layouts.app', ['blankPageTemplate' => true])

@section('title', 'Launch Pricing | Software on the Web')
@section('meta_description', 'Compare Free Launch and Premium Launch for listing your software on Software on the Web.')

@section('content')
    @php
        $siteStats = app(\App\Services\HeaderStatsService::class)->get();
        $stats = [
            'recent' => ['Outbound clicks in the last 4 complete weeks', app(\App\Services\PlatformStatsService::class)->clicksLastFourCompleteWeeks(), 'M3 3v18h18 M7 14l4-4 4 3 6-7'],
            ['Lifetime product clicks', $siteStats['product_clicks'], 'M3 3l7 18 2-8 7 7 2-2-7-7 8-2Z'],
            ['Products listed', $siteStats['public_products'], 'M12 2 2 7l10 5 10-5Z M2 12l10 5 10-5 M2 17l10 5 10-5'],
            ['AI reads', $siteStats['total_ai_reads'], 'M12 7V3H9 M4 10q0-3 3-3h10q3 0 3 3v8q0 3-3 3H7q-3 0-3-3Z M1 13v3m22-3v3M9 12v3m6-3v3'],
        ];
        $premiumPrice = \App\Support\PremiumLaunchPricing::display();
        $plans = [
            'free' => [
                'name' => 'Free Launch',
                'price' => '$0',
                'button' => 'Launch for free',
                'icon' => 'M2 10 22 2l-8 20-4-8Z M10 14 22 2',
                'features' => ['Public product listing', 'Choose an available launch date', 'badge' => 'Website badge required', 'Keep the badge live after launch'],
            ],
            'premium' => [
                'name' => 'Premium Launch',
                'price' => $premiumPrice,
                'button' => 'Launch Premium — '.$premiumPrice,
                'icon' => 'M7 14C9 7 14 2 22 2c0 8-5 13-12 15Z M9 9H5l-3 4 5 1m8 1v4l-4 3-1-5 M6 17q-3 0-4 5 5-1 5-4 M17 8a1.5 1.5 0 1 1-3 0 1.5 1.5 0 1 1 3 0Z',
                'features' => ['Permanent listing after approval', 'Choose an available launch date', 'No website badge required', 'Dofollow link to your product'],
            ],
        ];
        $steps = [
            'Submit your product' => 'Add your product details, images and link.',
            'Verify badge or pay' => 'Verify our badge on your site or pay '.$premiumPrice.' once.',
            'Schedule your launch' => 'Pick an available launch date.',
        ];
        $questions = [
            'What does Free Launch require?' => 'Add our badge and a link back to Software on the Web on a public page of your website. Verify that page in the submission form and keep the badge live after launch.',
            'Does paying affect my ranking?' => 'Payment covers the listing and its benefits. Organic rankings, traffic, and sales are never guaranteed.',
            'How do I choose a launch date?' => 'Available dates are shown in the submission form. Our team reviews products for suitability on both plans.',
        ];
    @endphp

    <header class="pb-7 pt-4 text-center sm:pb-10 sm:pt-8">
        <h1 class="text-3xl font-bold tracking-tight text-gray-900 sm:text-4xl lg:text-5xl">Launch your product. <span class="inline-block !text-primary-600">Get discovered.</span></h1>
        <p class="mt-3 text-gray-700 sm:text-lg">Launch free with a website badge or pay {{ $premiumPrice }} once. No subscriptions.</p>
    </header>

    <section id="launch-plans" aria-label="Choose your launch plan" class="grid scroll-mt-28 gap-5 md:grid-cols-2">
        @foreach($plans as $key => $plan)
            @php($premium = $key === 'premium')
            <article @class(['flex flex-col rounded-2xl border p-5 text-gray-900 lg:p-8', $premium ? 'border-primary-500 bg-primary-50' : 'border-gray-300 bg-white'])>
                <div class="flex flex-wrap items-center gap-3">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true" @class(['h-8 w-8', 'text-primary-600' => $premium])>
                        <path d="{{ $plan['icon'] }}"/>
                    </svg>
                    <h2 class="text-xl font-bold tracking-tight lg:text-2xl">{{ $plan['name'] }}</h2>
                    @if($premium)
                        <span class="rounded-full bg-primary-100 px-3 py-1 text-xs font-semibold text-primary-800 lg:ml-auto">One-time payment</span>
                    @endif
                </div>
                <p class="mt-5 flex flex-wrap items-baseline gap-2 border-b border-gray-200 pb-5 text-sm text-gray-600">
                    <strong class="text-5xl tracking-tight text-gray-900">{{ $plan['price'] }}</strong> USD per product
                </p>
                <ul class="mb-7 mt-5 flex-1 space-y-2 text-sm lg:text-base">
                    @foreach($plan['features'] as $type => $feature)
                        <li class="flex gap-3">
                            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="m4 12 5 5L20 6"/></svg>
                            <span>{{ $feature }}
                                @if($type === 'badge')
                                    <a href="{{ route('badges.index') }}" class="inline-block underline underline-offset-2 hover:text-primary-700 lg:ml-2">Preview badge</a>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('products.create', ['plan' => $key]) }}"
                   @class(['rounded-lg border px-3 py-3 text-center font-bold transition-colors', $premium ? 'border-primary-600 bg-primary-600 text-white hover:bg-primary-700' : 'border-gray-300 hover:bg-gray-50'])>
                    {{ $plan['button'] }} <span aria-hidden="true">→</span>
                </a>
            </article>
        @endforeach
    </section>
    <p class="mt-4 text-center text-sm text-gray-600">All submissions are subject to review.
        <a href="{{ route('refund-policy') }}" class="inline-block underline underline-offset-2">Refund policy</a>
    </p>

    <dl aria-label="Platform statistics" class="my-10 grid grid-cols-2 gap-y-6 md:grid-cols-4">
        @foreach($stats as $metric => [$label, $value, $icon])
            <div class="relative flex flex-col-reverse items-center justify-end gap-1 px-2 text-center">
                <dt class="text-xs text-gray-600 sm:text-base">
                    @if($metric === 'recent')
                        <a href="{{ route('stats') }}#weekly-clicks" class="underline underline-offset-2 hover:text-primary-700 after:absolute after:inset-0">{{ $label }}</a>
                    @else
                        {{ $label }}
                    @endif
                </dt>
                <dd class="flex items-center gap-2 text-lg font-bold tracking-tight text-gray-900 sm:text-3xl">
                    <svg class="hidden h-7 w-7 text-primary-600 lg:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                    @if($value === null)
                        <span aria-label="Unavailable">—</span>
                    @elseif($metric !== 'recent' && $value >= 10000)
                        {{ number_format(intdiv($value, 1000)) }}K+
                    @else
                        {{ number_format($value) }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>

    <section aria-labelledby="launch-steps" class="pt-4">
        <h2 id="launch-steps" class="scroll-mt-20 text-center text-3xl font-bold tracking-tight text-gray-900">How it works</h2>
        <ol class="mt-7 grid gap-6 md:grid-cols-3">
            @foreach($steps as $title => $description)
                <li class="flex gap-3">
                    <span aria-hidden="true" class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-primary-100 font-bold text-primary-700">{{ $loop->iteration }}</span>
                    <div>
                        <h3 class="font-bold text-gray-900 lg:text-lg">{{ $title }}</h3>
                        <p class="mt-1 text-sm text-gray-600">{{ $description }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </section>

    <section aria-labelledby="pricing-faq-title" class="my-12">
        <h2 id="pricing-faq-title" class="text-2xl font-bold text-gray-900">Pricing FAQ</h2>
        <div class="mt-4 divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
            @foreach($questions as $question => $answer)
                <details class="p-4">
                    <summary class="cursor-pointer font-semibold text-gray-900">{{ $question }}</summary>
                    <p class="mt-2 text-sm leading-relaxed text-gray-700">{{ $answer }}</p>
                </details>
            @endforeach
        </div>
        <p class="mt-4 text-sm text-gray-700">
            <a href="{{ route('faq') }}#launch-pricing" class="underline">Submission policy</a>
            · <a href="{{ route('refund-policy') }}" class="underline">Refund and cancellation policy</a>
        </p>
    </section>

    <section class="mb-10 rounded-xl border border-gray-200 bg-white p-8 text-center">
        <h2 class="text-2xl font-bold text-gray-900">Ready to launch?</h2>
        <a href="{{ route('products.create') }}" class="mt-4 inline-flex rounded-lg bg-primary-600 px-5 py-2.5 font-semibold text-white hover:bg-primary-700">Submit product</a>
    </section>
@endsection
