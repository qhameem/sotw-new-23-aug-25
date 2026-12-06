const desktop = { width: 1366, height: 768 };
const mobile = { width: 390, height: 844 };

export default async function auditPage({ page, context }) {
    const errors = [];
    const origins = new Set();
    let requests = 0;

    page.on('request', request => {
        const resource = new URL(request.url());
        if (resource.protocol === 'http:' || resource.protocol === 'https:') {
            requests += 1;
            origins.add(resource.origin);
        }
    });

    page.on('pageerror', error => {
        if (errors.length < 20) {
            // Avoid exporting arbitrary exception text from the inspected site.
            errors.push(String(error?.name || 'Error').replace(/[^a-z]/gi, '').slice(0, 40) || 'Error');
        }
    });

    await page.setViewport(desktop);
    const response = await page.goto(context.url, { waitUntil: 'domcontentloaded', timeout: 6500 });
    if (!response?.ok()) {
        throw new Error('Browser navigation did not return a successful response.');
    }
    await page.waitForNetworkIdle({ idleTime: 300, timeout: 1500 }).catch(() => {});

    const realm = page.mainFrame().isolatedRealm();
    const performance = await realm.evaluate(async () => {
        const navigation = window.performance.getEntriesByType('navigation')[0];
        if (!navigation) return null;
        let lcpMs = null;
        if (PerformanceObserver.supportedEntryTypes.includes('largest-contentful-paint')) {
            const observer = new PerformanceObserver(list => {
                lcpMs = list.getEntries().at(-1)?.startTime ?? null;
            });
            observer.observe({ type: 'largest-contentful-paint', buffered: true });
            await new Promise(resolve => setTimeout(resolve, 400));
            observer.disconnect();
        }
        return {
            domContentLoadedMs: Math.round(navigation.domContentLoadedEventEnd),
            loadMs: navigation.loadEventEnd ? Math.round(navigation.loadEventEnd) : null,
            lcpMs: lcpMs === null ? null : Math.round(lcpMs),
        };
    });
    if (performance) {
        const origin = new URL(page.url()).origin;
        performance.requests = requests;
        performance.thirdPartyOrigins = [...origins].filter(value => value !== origin).sort().slice(0, 50);
        performance.thirdPartyOriginCount = origins.size - Number(origins.has(origin));
    }

    const html = await page.content();
    const visibleText = await realm.evaluate(() => (document.body?.innerText ?? '').slice(0, 60000));
    let axeReady = false;
    if (context.axeSource) {
        try {
            await realm.evaluate(context.axeSource);
            axeReady = true;
        } catch {
            // Preserve layout and timing measurements when axe cannot load.
        }
    }

    async function inspectViewport(name) {
        const layout = await realm.evaluate(() => {
            const root = document.documentElement;
            const width = root.clientWidth;
            const height = root.clientHeight;
            const controls = document.querySelectorAll('main a[href], main button, form button, form input:not([type="hidden"]), [role="main"] button, [role="main"] a[href]');
            const blocked = [];
            for (const control of Array.from(controls).slice(0, 300)) {
                const rect = control.getBoundingClientRect();
                if (rect.width < 8 || rect.height < 8 || control.matches(':disabled') || control.closest('[inert], [aria-hidden="true"]')) continue;
                if (getComputedStyle(control).visibility !== 'visible' || getComputedStyle(control).pointerEvents === 'none') continue;
                const y = rect.top + rect.height / 2;
                const xs = [0.25, 0.5, 0.75].map(fraction => rect.left + rect.width * fraction);
                if (y <= 0 || y >= height || xs.some(x => x <= 0 || x >= width)) continue;
                const covered = xs.every(x => {
                    const top = document.elementFromPoint(x, y);
                    if (!top || control.contains(top) || top.contains(control)) return false;
                    for (let overlay = top; overlay && overlay !== document.body; overlay = overlay.parentElement) {
                        if (['fixed', 'sticky'].includes(getComputedStyle(overlay).position)) return true;
                    }
                    return false;
                });
                if (covered) {
                    blocked.push(control.tagName.toLowerCase() + (control.id ? '#' + control.id.slice(0, 100) : ''));
                }
                if (blocked.length >= 8) break;
            }
            return { width, overflow: Math.max(0, root.scrollWidth - width), blocked };
        });

        let accessibility = null;
        if (axeReady) {
            accessibility = await realm.evaluate(async () => {
                const rules = ['color-contrast', 'button-name', 'link-name', 'input-button-name', 'aria-command-name', 'label', 'target-size'];
                const formatNodes = (items, rule) => items
                    .filter(item => rule === 'color-contrast' ? item.id === rule : item.id !== 'color-contrast')
                    .flatMap(item => item.nodes.map(node => {
                        const target = node.target.flat(Infinity).filter(value => typeof value === 'string').join(' → ').slice(0, 220);
                        const detail = node.any[0]?.data;
                        const ratio = typeof detail?.contrastRatio === 'number' ? ' · ' + detail.contrastRatio + ':1' : '';
                        return item.id + ' · ' + target + ratio;
                    }));
                try {
                    const results = await Promise.race([
                        window.axe.run(document, { runOnly: { type: 'rule', values: rules }, iframes: false }),
                        new Promise((_, reject) => setTimeout(() => reject(new Error('axe timed out')), 2200)),
                    ]);
                    const measured = rule => {
                        const violations = formatNodes(results.violations, rule);
                        const incomplete = formatNodes(results.incomplete, rule);
                        return { count: violations.length, needsReview: incomplete.length, evidence: [...violations, ...incomplete].slice(0, 10) };
                    };
                    return { contrast: measured('color-contrast'), axe: measured('controls') };
                } catch {
                    return null;
                }
            });
        }

        return { name, layout, ...accessibility };
    }

    const viewportResults = [await inspectViewport('Desktop')];
    await page.setViewport(mobile);
    await realm.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    viewportResults.push(await inspectViewport('Mobile'));

    return { html: html.length <= 2_000_000 ? html : null, visibleText, measurements: { viewports: viewportResults, performance, errors } };
}
