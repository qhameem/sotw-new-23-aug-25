@php
    $periods = \App\Support\WeeklyDiscovery::PERIODS;
    $snapshot = \App\Support\WeeklyDiscovery::trendingSnapshot();
    $lists = $snapshot['lists'];
    $default = $lists[3]->isEmpty() ? 7 : 3;
@endphp
@if($lists[7]->isNotEmpty())
    <section class="weekly-leaders" x-data="{ period: {{ $default }}, expanded: false }">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="flex items-center gap-2 text-base font-semibold text-gray-900">
                <svg class="text-primary-500" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round" aria-hidden="true"><path d="M2 18l7-7 4 4 9-10M15 5h7v7"/></svg>
                Trending
            </h2>
            <div class="flex rounded-lg bg-gray-100 p-0.5" role="group" aria-label="Trending period">
                @foreach($periods as $days => $label)
                    <button type="button" class="rounded-md px-2 py-1 aria-pressed:bg-white aria-pressed:font-semibold aria-pressed:text-gray-900 aria-pressed:shadow-sm"
                        :aria-pressed="period === {{ $days }}" @click="period = {{ $days }}; expanded = false">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        @foreach($lists as $days => $leaders)
            <div x-show="period === {{ $days }}" @if($days !== $default) x-cloak @endif>
                <p class="mt-1 mb-2">Outbound clicks, {{ $days === 1 ? 'today' : "last $days days" }}</p>
                @forelse($leaders as $tool)
                    <a href="{{ route('products.show', $tool->slug) }}" wire:navigate.hover
                        @if($loop->index >= 4) x-cloak x-show="expanded" @endif>
                        <span class="w-4 shrink-0 text-center">{{ $tool->rank_label }}</span>
                        @if($logo = \App\Support\ProductLogo::url($tool))
                            <img src="{{ $logo }}" alt="" width="36" height="36" loading="lazy" class="size-9 shrink-0 rounded-lg object-contain">
                        @else
                            <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary-50 font-semibold text-primary-700">{{ Str::upper(Str::substr($tool->name, 0, 2)) }}</span>
                        @endif
                        <span class="min-w-0 flex-1">
                            <span class="flex items-baseline justify-between gap-2">
                                <strong class="truncate text-sm font-semibold text-gray-900" title="{{ $tool->name }}">{{ $tool->name }}</strong>
                                <span class="shrink-0"><b class="font-medium text-gray-900">{{ number_format($tool->trending_clicks) }}</b> {{ Str::plural('click', $tool->trending_clicks) }}</span>
                            </span>
                            <span class="flex items-center justify-between gap-2">
                                <span class="truncate">{{ \App\Support\WeeklyDiscovery::facets($tool)['category'][0] ?? '' }}</span>
                                @php $change = $tool->click_change; @endphp
                                @if($change === null)
                                    <span class="rounded bg-blue-50 px-1 text-blue-700" title="No clicks in the previous period">New</span>
                                @else
                                    <span class="shrink-0 {{ $change > 0 ? 'text-green-700' : ($change < 0 ? 'text-red-600' : '') }}" title="Compared with the previous {{ $days }} {{ Str::plural('day', $days) }}">
                                        {{ $change > 0 ? '↗' : ($change < 0 ? '↘' : '') }} {{ abs($change) }}%
                                    </span>
                                @endif
                            </span>
                            <span aria-hidden="true" class="mt-1 block h-[3px] rounded-full bg-gray-100">
                                <span class="block h-full rounded-full {{ $tool->click_share == 100 ? 'bg-blue-500' : 'bg-gray-400' }}" style="width: {{ $tool->click_share }}%"></span>
                            </span>
                        </span>
                    </a>
                @empty
                    <p class="py-3">No outbound clicks yet.</p>
                @endforelse
                <div class="flex flex-wrap justify-between gap-2 pt-3">
                    <span>Updated {{ $snapshot['at']->diffForHumans() }}</span>
                    @if($leaders->count() > 4)
                        <button type="button" class="font-medium text-blue-700" :aria-expanded="expanded" @click="expanded = !expanded"
                            x-text="expanded ? 'Show less' : 'View top {{ $leaders->count() }} →'"></button>
                    @endif
                </div>
            </div>
        @endforeach
    </section>
@endif
