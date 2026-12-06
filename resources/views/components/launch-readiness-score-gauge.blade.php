@props(['score', 'label', 'prominent' => false])

@php
    $value = $score === null ? null : max(0, min(100, (int) $score));
    $tone = match (true) {
        $value === null => 'text-slate-500',
        $value >= 90 => 'text-emerald-700',
        $value >= 75 => 'text-amber-700',
        $value >= 55 => 'text-orange-700',
        default => 'text-rose-700',
    };
@endphp

<div role="img" aria-label="{{ $label }}: {{ $value === null ? 'unavailable' : $value.' out of 100' }}"
    {{ $attributes->class(['relative w-full shrink-0 text-center', 'max-w-40' => $prominent, 'max-w-28' => !$prominent, $tone]) }}>
    <svg viewBox="0 0 120 66" class="block w-full" aria-hidden="true">
        <path d="M6 60 A54 54 0 0 1 114 60" fill="none" stroke="currentColor" stroke-width="6"
            stroke-linecap="round" class="text-slate-200" />
        @if($value > 0)
            <path d="M6 60 A54 54 0 0 1 114 60" fill="none" stroke="currentColor" stroke-width="6"
                stroke-linecap="round" pathLength="100" stroke-dasharray="{{ $value }} 100" />
        @endif
    </svg>
    <span aria-hidden="true" class="absolute inset-x-0 bottom-[9%] flex flex-col items-center leading-none">
        <span @class(['font-bold tabular-nums', 'text-3xl' => $prominent, 'text-xl' => !$prominent])>{{ $value ?? '—' }}</span>
        <span class="mt-1 text-[10px] font-medium text-slate-600">/ 100</span>
    </span>
</div>
