export default function weeklyDiscovery() {
    let rows = [];
    let observer;
    let signupObserver;
    return {
        category: '',
        chips: [],
        expanded: false,
        count: 0,

        init() {
            rows = Array.from(this.$root.querySelectorAll('[data-facets]'), el => ({
                el,
                facets: JSON.parse(el.dataset.facets),
            }));
            const counts = new Map();
            for (const row of rows) {
                for (const name of new Set(row.facets.category)) {
                    counts.set(name, (counts.get(name) || 0) + 1);
                }
            }
            this.chips = [{ value: '', count: rows.length }, ...Array.from(counts, ([value, count]) => ({ value, count }))
                .sort((a, b) => b.count - a.count || a.value.localeCompare(b.value))];
            this.$watch('category', () => {
                this.refresh();
                this.$nextTick(() => this.fitCategories());
            });
            this.$watch('expanded', () => this.$nextTick(() => this.fitCategories()));
            observer = new ResizeObserver(() => this.fitCategories());
            observer.observe(this.$refs.categories);
            this.refresh();
        },

        refresh() {
            const visible = rows.filter(row => {
                const match = !this.category || row.facets.category.includes(this.category);
                row.el.hidden = !match;
                return match;
            });
            this.count = visible.length;
            const signup = this.$root.querySelector('[data-newsletter-signup]');
            if (signup) {
                const fifth = visible.filter(row => row.el.dataset.rank)[4]?.el;
                signup.hidden = !fifth;
                signupObserver?.disconnect();
                if (fifth) {
                    if (fifth.nextElementSibling !== signup) fifth.after(signup);
                    signupObserver ??= new ResizeObserver(([entry]) => {
                        signup.style.minHeight = entry.target.getBoundingClientRect().height + 'px';
                    });
                    signupObserver.observe(fifth);
                }
            }
        },

        fitCategories() {
            const { categories, more } = this.$refs;
            const buttons = [...categories.querySelectorAll('button[aria-pressed]')];
            buttons.forEach(button => button.hidden = false);
            more.hidden = true;
            if (window.matchMedia('(max-width: 900px)').matches) return;

            const gap = parseFloat(getComputedStyle(categories).columnGap);
            const widths = buttons.map(button => button.getBoundingClientRect().width + gap);
            let available = categories.clientWidth + gap;
            if (widths.reduce((sum, width) => sum + width, 0) <= available) return;

            more.hidden = false;
            if (this.expanded) return;
            available -= more.getBoundingClientRect().width + gap;
            buttons.forEach((button, i) => {
                if (button.getAttribute('aria-pressed') === 'true') available -= widths[i];
            });
            buttons.forEach((button, i) => {
                if (button.getAttribute('aria-pressed') === 'true') return;
                button.hidden = widths[i] > available;
                if (!button.hidden) available -= widths[i];
            });
        },

        destroy() {
            observer?.disconnect();
            signupObserver?.disconnect();
        },
    };
}
