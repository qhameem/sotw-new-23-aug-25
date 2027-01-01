@props(['sidebar' => true, 'enabled' => true])

<div {{ $attributes->class([
    'weekly-wrap weekly-layout' => $enabled,
    'directory-single' => $enabled && !$sidebar,
]) }}>
    {{ $slot }}
</div>
