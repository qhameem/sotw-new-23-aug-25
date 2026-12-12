const storageKey = 'sotw:bookmarks:v1';

export default function weeklyDiscovery() {
    let rows = [];
    return {
        tab: 'top',
        filters: { category: '', pricing: '', platform: '' },
        options: {},
        names: {},
        saved: [],
        selected: [],
        comparing: false,
        count: 0,
        temporary: false,

        init() {
            try {
                const ids = JSON.parse(localStorage.getItem(storageKey) || '[]');
                if (Array.isArray(ids)) this.saved = ids.filter(Number.isInteger);
            } catch {
                this.temporary = true;
            }
            rows = Array.from(this.$root.querySelectorAll('[data-facets]'), (el, index) => ({
                el, index, id: Number(el.dataset.productId),
                facets: JSON.parse(el.dataset.facets),
                clicks: Number(el.dataset.clicks),
                newest: Number(el.dataset.published),
            }));
            this.names = Object.fromEntries(rows.map(({ el }) => [
                el.dataset.slug, el.querySelector('[itemprop="name"]').textContent.trim(),
            ]));
            for (const key of Object.keys(this.filters)) {
                this.options[key] = [...new Set(rows.flatMap(row => row.facets[key]))].sort((a, b) => a.localeCompare(b));
            }
            this.$watch('filters', () => this.refresh());
            this.refresh();
        },

        refresh() {
            const saved = new Set(this.saved);
            const visible = rows.filter(row => {
                const match = (this.tab !== 'saved' || saved.has(row.id)) &&
                    Object.entries(this.filters).every(([key, value]) => !value || row.facets[key].includes(value));
                row.el.hidden = !match;
                return match;
            });
            if (this.tab === 'clicks' || this.tab === 'newest') {
                visible.sort((a, b) => b[this.tab] - a[this.tab] || a.index - b.index);
            }
            visible.forEach((row, i) => {
                row.el.style.order = this.tab === 'top' ? row.index : i;
            });
            this.count = visible.length;
        },

        showTab(tab) {
            this.tab = tab;
            this.refresh();
        },

        save(id) {
            this.saved = this.saved.includes(id) ? this.saved.filter(item => item !== id) : [...this.saved, id];
            try {
                localStorage.setItem(storageKey, JSON.stringify(this.saved));
            } catch {
                this.temporary = true;
            }
            this.refresh();
        },

        compare(slug) {
            if (this.selected.includes(slug)) {
                this.selected = this.selected.filter(item => item !== slug);
            } else if (this.selected.length < 2) {
                this.selected.push(slug);
            }
        },
    };
}
