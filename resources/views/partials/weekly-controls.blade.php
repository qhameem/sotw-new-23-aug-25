<div class="weekly-controls" x-cloak>
    <div class="weekly-chips" x-ref="categories" role="group" aria-label="Filter by category">
        <template x-for="chip in chips" :key="chip.value">
            <button type="button" :title="chip.value || 'All'" :aria-pressed="category === chip.value" @click="category = chip.value">
                <span x-text="chip.value || 'All'"></span> <span x-text="chip.count"></span>
            </button>
        </template>
        <button type="button" class="weekly-more" x-ref="more" :aria-expanded="expanded"
            @click="expanded = !expanded" x-text="expanded ? 'Show less' : 'More +'"></button>
    </div>
    <div class="weekly-status" x-show="category">
        <span role="status" x-text="count + (count === 1 ? ' result' : ' results')"></span>
        <button type="button" x-show="category" @click="category = ''"><span x-text="category"></span> ×</button>
    </div>
</div>
