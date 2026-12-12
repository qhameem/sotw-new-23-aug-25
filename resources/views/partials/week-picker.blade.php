@php
    $formatRange = fn ($start, $end) => $start->format('M j').' – '.$end->format('M j');
    $weeks = collect($weekNavigationItems ?? [])->reverse()->values();
    $selectedIndex = $weeks->search(fn ($week) => $week['isSelected']);
    $previous = $selectedIndex === false ? null : $weeks->get($selectedIndex + 1);
    $next = $selectedIndex === false ? null : $weeks->get($selectedIndex - 1);
    $today = now();
    $thisWeek = $today->format('o-W');
    $lastWeek = $today->copy()->subWeek()->format('o-W');
    $groups = $weeks->map(function ($week) {
        return $week + ['start' => now()->setISODate($week['year'], $week['week'])];
    })->groupBy(fn ($week) => $week['start']->format('F Y'));
@endphp

<div class="week-picker" x-data="{
    open: false,
    more: false,
    updateFade() {
        const list = this.$refs.weeks;
        this.more = list.scrollTop + list.clientHeight < list.scrollHeight - 1;
    }
}" @click.outside="open = false" @keydown.escape="if (open) { open = false; $refs.trigger.focus() }">
    @foreach(['Previous week' => [$previous, '‹'], 'Next week' => [$next, '›']] as $label => [$neighbor, $arrow])
        @if($loop->last)
            <button type="button" class="week-trigger" x-ref="trigger" aria-controls="week-picker-list"
                :aria-expanded="open" @click="open = !open; if (open) $nextTick(() => updateFade())">
                {{ $formatRange($startOfWeek, $endOfWeek) }} <svg class="shrink-0" width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                    <path d="m4 6 4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </button>
        @endif
        @if($neighbor)
            <a class="week-arrow" href="{{ $neighbor['url'] }}" aria-label="{{ $label }}">{{ $arrow }}</a>
        @else
            <button class="week-arrow" type="button" aria-label="{{ $label }}" disabled>{{ $arrow }}</button>
        @endif
    @endforeach

    <div class="week-menu" x-show="open" x-cloak>
        <div id="week-picker-list" class="week-list" x-ref="weeks" @scroll.passive="updateFade()" @resize.window="if (open) updateFade()">
            @foreach($groups as $month => $entries)
                <section>
                    <h3>{{ $month }}</h3>
                    @foreach($entries as $week)
                        @php $key = $week['start']->format('o-W'); @endphp
                        <a href="{{ $week['url'] }}" @if($week['isSelected']) aria-current="page" @endif>
                            {{ $formatRange($week['start'], $week['start']->copy()->addDays(6)) }}
                            @if($key === $thisWeek || $key === $lastWeek)
                                <span>{{ $key === $thisWeek ? 'This week' : 'Last week' }}</span>
                            @endif
                        </a>
                    @endforeach
                </section>
            @endforeach
        </div>
        <div class="week-fade" x-show="more" aria-hidden="true"></div>
    </div>
</div>
