<div class="weekly-controls" x-cloak>
    <div class="weekly-tabs">
        @foreach(['top' => 'Top picks', 'newest' => 'Newest', 'clicks' => 'Most clicked', 'saved' => 'Saved'] as $key => $label)
            <button type="button" :aria-pressed="tab === '{{ $key }}'" @click="showTab('{{ $key }}')">{{ $label }}</button>
        @endforeach
    </div>
    <div class="weekly-filters">
        @foreach(['category' => 'Category', 'pricing' => 'Pricing', 'platform' => 'Platform'] as $key => $label)
            <div class="weekly-filter" x-show="options.{{ $key }}?.length" :class="{ 'weekly-filter-active': filters.{{ $key }} }">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    @switch($key)
                        @case('category')
                            <path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z" />
                            @break
                        @case('pricing')
                            <path d="M3 3h8l10 10-8 8L3 11zM7 7h.01" />
                            @break
                        @case('platform')
                            <path d="M3 4h18v12H3zM12 16v4M8 20h8" />
                            @break
                    @endswitch
                </svg>
                <span class="weekly-filter-tooltip" aria-hidden="true">{{ $label }}</span>
                <select aria-label="{{ $label }}" x-model="filters.{{ $key }}">
                    <option value="">{{ $label }}</option>
                    <template x-for="value in options.{{ $key }}" :key="value">
                        <option :value="value" x-text="value"></option>
                    </template>
                </select>
            </div>
        @endforeach
        <button type="button" :aria-pressed="comparing" @click="comparing = !comparing; selected = []">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M8 4H3v16h5zM16 4h5v16h-5zM12 2v20"/></svg>
            <span x-text="comparing ? 'Cancel' : 'Compare'"></span>
        </button>
    </div>
    <div class="weekly-status" x-show="Object.values(filters).some(Boolean) || tab === 'saved' || comparing || temporary">
        <span role="status" x-text="count + (count === 1 ? ' result' : ' results')"></span>
        <button type="button" x-show="Object.values(filters).some(Boolean)" @click="filters = {category:'', pricing:'', platform:''}">Clear filters</button>
        <span x-show="temporary">Bookmarks are temporary.</span>
        <span x-show="tab === 'saved' && !temporary">Showing this week’s bookmarks on this browser.</span>
        <span x-show="comparing && selected.length < 2" x-text="selected.length ? 'Select one more product' : 'Select two products'"></span>
        <template x-for="slug in selected" :key="slug">
            <button type="button" @click="compare(slug)" :aria-label="'Remove ' + names[slug]" x-text="names[slug] + ' ×'"></button>
        </template>
        <a x-show="selected.length === 2" :href="selected.length === 2 ? '{{ route('pseo.compare', ['params' => 'first-vs-second']) }}'.replace('first-vs-second', [...selected].sort().map(encodeURIComponent).join('-vs-')) : null">Compare selected →</a>
    </div>
</div>
