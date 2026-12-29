@props([
    'padding' => 'px-4',
    'hideDesktop' => false,
])

@php
    $titleText = trim(strip_tags((string) $title));
    $hasActions = isset($actions) && trim((string) $actions) !== '';
    $hasBeforeTitle = isset($before_title) && trim((string) $before_title) !== '';
    $hasBelowHeader = isset($below_header) && trim((string) $below_header) !== '';
@endphp

@if($titleText !== '' || $hasActions || $hasBeforeTitle || $hasBelowHeader)
    <div @class([$hideDesktop ? 'md:hidden' : '', $padding, 'min-w-0 py-3'])>
        @if($hasBeforeTitle)
            <div class="mb-3 hidden md:block">{{ $before_title }}</div>
        @endif

        <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
            @if($titleText !== '')
                @if(str_contains((string) $title, '<'))
                    <div class="min-w-0 max-w-full break-words">{{ $title }}</div>
                @else
                    <h1 class="min-w-0 break-words text-xl font-semibold tracking-tight text-gray-900">{{ $titleText }}</h1>
                @endif
            @endif

            @if($hasActions)
                <div class="min-w-0 max-w-full">{{ $actions }}</div>
            @endif
        </div>

        @if($hasBelowHeader)
            {{ $below_header }}
        @endif
    </div>
@endif
