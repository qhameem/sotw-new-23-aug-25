@php
    $newsletterFormId = 'newsletter-email-'.$placement;
    $submittedHere = old('source') === $placement;
@endphp

@unless (\App\Models\NewsletterSubscriber::confirmedForRequest() && !session('newsletter_success'))
<div data-newsletter-signup class="my-5 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
    @if (session('newsletter_success'))
        <p class="text-sm text-green-700" role="status">{{ session('newsletter_success') }}</p>
    @else
        @if($placement !== 'newsletter_page')
            <h2 class="text-base font-semibold text-gray-900">
                <span class="hidden md:inline">Get the week’s top 10 software launches in your inbox</span>
                <span class="md:hidden">Get the weekly top 10 in your inbox</span>
            </h2>
            <p class="mt-1 text-sm text-gray-600">Every Monday. Free.</p>
        @endif
        <form method="POST" action="{{ route('newsletter.store') }}" class="mt-2">
            @csrf
            <input type="hidden" name="device" x-data x-init="$el.value = matchMedia('(max-width: 767px)').matches ? 'mobile' : 'desktop'">
            <input type="hidden" name="source" value="{{ $placement }}">
            <input class="hidden" aria-hidden="true" name="company" type="text" tabindex="-1" autocomplete="off">
            <div class="flex items-center gap-2">
                @auth
                    <span class="min-w-0 flex-1 break-all text-sm text-gray-600">{{ auth()->user()->email }}</span>
                @else
                    <label for="{{ $newsletterFormId }}" class="sr-only">Email address</label>
                    <input id="{{ $newsletterFormId }}" name="email" type="email" value="{{ $submittedHere ? old('email') : '' }}" required autocomplete="email" maxlength="254" placeholder="name@example.com"
                        class="w-0 min-w-0 flex-1 rounded-lg border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                @endauth
                <button type="submit" name="consent" value="1" class="shrink-0 rounded-lg bg-primary-600 px-3 py-2 text-sm font-semibold text-white hover:bg-primary-700">Subscribe</button>
            </div>
            <p class="mt-2 text-xs text-gray-500">By subscribing, you agree to receive our newsletter. Unsubscribe anytime.</p>
            @if ($submittedHere && isset($errors) && $errors->newsletter->any())
                <p role="alert" class="mt-2 text-xs text-red-600">{{ $errors->newsletter->first() }}</p>
            @endif
        </form>
    @endif
</div>
@endunless
