@php $leaders = \App\Support\WeeklyDiscovery::dailyLeaders(); @endphp
@if($leaders->isNotEmpty())
    <section class="weekly-leaders">
        <h2 class="flex items-center gap-2 text-base font-semibold text-gray-900">
            <svg class="text-primary-500" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 18l7-7 4 4 9-10M15 5h7v7"/></svg>
            Trending today
        </h2>
        <p class="text-xs text-gray-600">Ranked by outbound clicks</p>
        @foreach($leaders as $tool)
            <a href="{{ route('products.show', $tool->slug) }}" wire:navigate.hover>
                @if($logo = \App\Support\ProductLogo::url($tool))
                    <img src="{{ $logo }}" alt="" width="34" height="34" class="rounded-lg object-contain">
                @endif
                <span class="min-w-0 flex-1 truncate font-medium">{{ $tool->name }}</span>
                <span class="text-xs text-gray-600">{{ number_format($tool->today_clicks) }}
                    <span class="weekly-meter"><span style="width:{{ round(100 * $tool->today_clicks / $leaders->first()->today_clicks) }}%"></span></span>
                </span>
            </a>
        @endforeach
    </section>
@endif
