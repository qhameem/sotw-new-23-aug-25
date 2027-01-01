@php
    $newsletterFormId = 'newsletter-email-'.$placement;
    $compact = in_array($placement, ['home_top', 'weekly_list', 'catalog_list', 'category_list'], true);
    $submittedHere = old('source') === $placement;
@endphp

@unless (\App\Models\NewsletterSubscriber::confirmedForRequest() && !session('newsletter_success'))
<div @if($placement !== 'newsletter_page') data-newsletter-signup @endif @if($compact) x-data="{ dismissed: false }" x-show="!dismissed" @endif class="my-5 rounded-xl bg-white p-4">
    @if (session('newsletter_success'))
        <p class="text-sm text-green-700" role="status">{{ session('newsletter_success') }}</p>
    @else
        @if($compact)
            <span class="weekly-signup-icon" aria-hidden="true">
                <x-phosphor-envelope-simple-fill class="size-5" />
            </span>
            <button type="button" class="weekly-signup-dismiss" aria-label="Dismiss newsletter signup" @click="dismissed = true">
                <x-phosphor-x class="size-4" aria-hidden="true" />
            </button>
            <div class="weekly-signup-copy">
                <h2>Weekly top 10 launches</h2>
                <p>Free every Monday. Unsubscribe anytime.</p>
            </div>
        @elseif($placement !== 'newsletter_page')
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
                <button type="submit" name="consent" value="1" class="shrink-0 rounded-lg bg-primary-500 px-3 py-2 text-sm font-semibold text-[var(--color-primary-button-text)] hover:bg-primary-600">Subscribe</button>
            </div>
            @unless($compact)
                <p class="mt-2 text-xs text-gray-500">By subscribing, you agree to receive our newsletter. Unsubscribe anytime.</p>
            @endunless
            @if ($submittedHere && isset($errors) && $errors->newsletter->any())
                <p role="alert" class="mt-2 text-xs text-red-600">{{ $errors->newsletter->first() }}</p>
            @endif
        </form>
    @endif
</div>
@endunless
