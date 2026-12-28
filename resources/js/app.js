// Components will be dynamically imported
import axios from 'axios';
import weeklyDiscovery from './weeklyDiscovery';
import homeHeroRotation from './homeHeroRotation';

function syncSiteHeaderOffset() {
    const header = document.querySelector('[data-site-top-bar]');

    if (!header || window.matchMedia('(max-width: 767px)').matches) {
        document.documentElement.style.removeProperty('--site-header-offset');
        document.documentElement.style.removeProperty('--site-content-offset');
        return;
    }

    const headerBottom = Math.max(0, Math.ceil(header.getBoundingClientRect().bottom));
    const layout = document.querySelector('[data-site-content-layout]');
    const contentTop = layout ? layout.getBoundingClientRect().top + window.scrollY : 0;
    const contentOffset = Math.max(0, Math.ceil(headerBottom - contentTop));
    const rootStyle = document.documentElement.style;
    if (rootStyle.getPropertyValue('--site-header-offset') !== `${headerBottom}px`) {
        rootStyle.setProperty('--site-header-offset', `${headerBottom}px`);
    }
    if (rootStyle.getPropertyValue('--site-content-offset') !== `${contentOffset}px`) {
        rootStyle.setProperty('--site-content-offset', `${contentOffset}px`);
    }
}

let observedHeader;
const headerResizeObserver = new ResizeObserver(syncSiteHeaderOffset);
const headerMutationObserver = new MutationObserver(syncSiteHeaderOffset);

function initializeSiteHeaderOffset() {
    const header = document.querySelector('[data-site-top-bar]');

    syncSiteHeaderOffset();

    if (header === observedHeader) {
        return;
    }

    observedHeader = header;
    headerResizeObserver.disconnect();
    headerMutationObserver.disconnect();

    if (!header) {
        return;
    }

    headerResizeObserver.observe(header);
    headerMutationObserver.observe(header, {
        attributes: true,
        attributeFilter: ['class', 'style'],
    });
    for (const element of [document.body, document.documentElement]) {
        headerMutationObserver.observe(element, { attributes: true, attributeFilter: ['class', 'style'] });
    }
}

// Add this line to set the CSRF token for all Axios requests
axios.defaults.headers.common['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

const authSyncTabId = (() => {
    const existing = sessionStorage.getItem('authSyncTabId');

    if (existing) {
        return existing;
    }

    const generated = window.crypto?.randomUUID?.() ?? `tab-${Date.now()}-${Math.random().toString(16).slice(2)}`;
    sessionStorage.setItem('authSyncTabId', generated);

    return generated;
})();

const authSyncChannel = 'BroadcastChannel' in window ? new BroadcastChannel('auth-sync') : null;

function showAuthFeedbackToast(message) {
    const existing = document.getElementById('auth-feedback-toast');

    if (existing) {
        existing.remove();
    }

    const toast = document.createElement('div');
    toast.id = 'auth-feedback-toast';
    toast.className = 'fixed right-5 top-5 z-[200] rounded-full bg-gray-900 px-4 py-2 text-sm font-semibold text-white shadow-lg';
    toast.textContent = message;
    document.body.appendChild(toast);
}

function publishAuthSyncEvent(type) {
    const payload = {
        type,
        origin: authSyncTabId,
        timestamp: Date.now(),
    };

    localStorage.setItem('auth-sync-event', JSON.stringify(payload));
    authSyncChannel?.postMessage(payload);
}

function handleIncomingAuthSync(payload) {
    if (!payload || payload.origin === authSyncTabId) {
        return;
    }

    const currentState = document.body?.dataset?.authSessionState ?? 'guest';
    const shouldRefresh =
        (payload.type === 'signed-in' && currentState !== 'authenticated') ||
        (payload.type === 'signed-out' && currentState !== 'guest');

    if (!shouldRefresh) {
        return;
    }

    showAuthFeedbackToast(
        payload.type === 'signed-in'
            ? 'Signed in in another tab. Refreshing...'
            : 'Signed out in another tab. Refreshing...'
    );

    window.setTimeout(() => {
        window.location.reload();
    }, 500);
}

window.addEventListener('storage', (event) => {
    if (event.key !== 'auth-sync-event' || !event.newValue) {
        return;
    }

    try {
        handleIncomingAuthSync(JSON.parse(event.newValue));
    } catch (error) {
        console.error('Unable to parse auth sync event:', error);
    }
});

authSyncChannel?.addEventListener('message', (event) => {
    handleIncomingAuthSync(event.data);
});

function firstValidationError(payload) {
    if (!payload || typeof payload !== 'object') {
        return null;
    }

    if (typeof payload.message === 'string' && payload.message.length > 0) {
        return payload.message;
    }

    if (!payload.errors || typeof payload.errors !== 'object') {
        return null;
    }

    const firstKey = Object.keys(payload.errors)[0];

    if (!firstKey || !Array.isArray(payload.errors[firstKey]) || payload.errors[firstKey].length === 0) {
        return null;
    }

    return payload.errors[firstKey][0];
}

function normalizeCollectionOptions(collections) {
    if (!Array.isArray(collections)) {
        return [];
    }

    return collections.map((collection) => ({
        id: collection.id ?? null,
        name: collection.name ?? '',
        visibility: collection.visibility ?? 'public',
        selected: Boolean(collection.selected),
        comment: collection.comment ?? '',
        is_default: Boolean(collection.is_default),
        default_name: collection.default_name ?? null,
        url: collection.url ?? null,
    }));
}

function registerAlpineComponents(Alpine) {
    Alpine.data('weeklyDiscovery', weeklyDiscovery);
    Alpine.data('homeHeroRotation', homeHeroRotation);
    Alpine.data('upvote', (
        isUpvoted,
        initialVotesCount,
        productId,
        productSlug,
        isAuthenticated,
        csrfToken,
        initialOutboundClicks = 0,
        initialImpressions = 0,
        useMomentumDisplay = false
    ) => ({
        isUpvoted: isUpvoted,
        votesCount: initialVotesCount,
        outboundClicksCount: Number(initialOutboundClicks) || 0,
        impressionsCount: Number(initialImpressions) || 0,
        useMomentumDisplay: Boolean(useMomentumDisplay),
        errorMessage: '',

        showNumericVotes() {
            return !this.useMomentumDisplay || this.votesCount >= 4;
        },

        displayCount() {
            if (this.showNumericVotes()) {
                return this.votesCount;
            }

            if (this.outboundClicksCount >= 3 || this.impressionsCount >= 25) {
                return 'Rising';
            }

            return 'New';
        },

        displaySubtext() {
            if (!this.useMomentumDisplay || this.showNumericVotes()) {
                return '';
            }

            if (this.votesCount <= 1) {
                return '';
            }

            return `${this.votesCount} votes`;
        },

        async toggleUpvote() {
            if (!isAuthenticated) {
                window.location.href = '/login';
                return;
            }

            try {
                const response = await fetch(`/products/${productId}/upvote`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        product_id: productId,
                    }),
                });

                if (response.ok) {
                    const data = await response.json();
                    this.isUpvoted = data.is_upvoted;
                    this.votesCount = data.votes_count;
                    this.errorMessage = '';
                } else {
                    const errorData = await response.json();
                    this.errorMessage = errorData.message || 'An error occurred while processing your request';
                }
            } catch (error) {
                console.error('Error toggling upvote:', error);
                this.errorMessage = 'Network error occurred. Please try again.';
            }
        }
    }));

    Alpine.data('productCollectionSaver', (config) => ({
        collections: normalizeCollectionOptions(config.collections),
        syncUrl: config.syncUrl,
        csrfToken: config.csrfToken,
        submitting: false,
        message: '',
        errorMessage: '',
        newCollection: {
            enabled: false,
            name: '',
            visibility: 'public',
            comment: '',
        },

        selectedCollectionsPayload() {
            return this.collections
                .filter((collection) => collection.selected)
                .map((collection) => ({
                    id: collection.id,
                    default_name: collection.default_name,
                    comment: typeof collection.comment === 'string' ? collection.comment.trim() : '',
                }));
        },

        newCollectionPayload() {
            if (!this.newCollection.enabled) {
                return {};
            }

            const name = this.newCollection.name.trim();

            if (name === '') {
                return {};
            }

            return {
                name,
                visibility: this.newCollection.visibility,
                comment: this.newCollection.comment.trim(),
            };
        },

        resetNewCollection() {
            this.newCollection = {
                enabled: false,
                name: '',
                visibility: 'public',
                comment: '',
            };
        },

        async save() {
            this.submitting = true;
            this.errorMessage = '';
            this.message = '';

            try {
                const response = await fetch(this.syncUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        collections: this.selectedCollectionsPayload(),
                        new_collection: this.newCollectionPayload(),
                    }),
                });

                const payload = await response.json();

                if (!response.ok) {
                    this.errorMessage = firstValidationError(payload) || 'We could not save your collections.';
                    return;
                }

                this.collections = normalizeCollectionOptions(payload.collections);
                this.resetNewCollection();
                this.message = payload.message || 'Saved to your collections.';

                window.dispatchEvent(new CustomEvent('product-collections-synced', {
                    detail: {
                        isSaved: Boolean(payload.is_saved),
                        savedCollectionCount: Number(payload.saved_collection_count ?? 0),
                    },
                }));

                window.setTimeout(() => {
                    window.dispatchEvent(new CustomEvent('close-modal', { detail: 'product-save-modal' }));
                }, 250);
            } catch (error) {
                console.error('Error saving product collections:', error);
                this.errorMessage = 'Network error occurred. Please try again.';
            } finally {
                this.submitting = false;
            }
        },
    }));

    Alpine.data('launchReadinessAnalyzer', (config = {}) => ({
        csrfToken: config.csrfToken ?? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
        toolName: config.toolName ?? 'Website Launch Checker',
        submitting: false,
        scanProgress: '',
        hasScanResult: config.hasScanResult ?? false,
        errorMessage: '',
        noticeMessage: config.initialNotice ?? '',
        shareModalOpen: false,
        shareResultUrl: '',
        shareTargetName: '',
        shareLaunchScore: null,
        sharePassedChecks: 0,
        shareWarningChecks: 0,
        shareFailedChecks: 0,
        shareLinkCopied: false,
        fixPromptModalOpen: false,
        fixPrompt: '',
        fixPromptCopied: false,
        fixPromptTrigger: null,
        previousBodyOverflow: '',
        previousBodyPaddingRight: '',

        async submitAnalyze(event) {
            const form = event.target;
            this.submitting = true;
            this.scanProgress = 'loading the website';
            this.errorMessage = '';
            this.closeShareModal();

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(form),
                    credentials: 'same-origin',
                });

                let payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    this.errorMessage = firstValidationError(payload) || 'We could not analyze this site right now.';
                    return;
                }

                if (payload.waiting_to_render) {
                    window.history.replaceState({ launchReadiness: true }, '', payload.result_url);
                    this.scanProgress = payload.progress_step || 'waiting for a browser slot';
                    payload = await this.waitForScan(payload.result_url);
                }

                this.displayScan(payload, true);
            } catch (error) {
                console.error('Launch readiness analyze error:', error);
                this.errorMessage = 'Could not retrieve the scan result. Please try again.';
            } finally {
                this.submitting = false;
            }
        },

        async init() {
            if (!config.pendingResultUrl) return;
            this.submitting = true;
            try {
                this.displayScan(await this.waitForScan(config.pendingResultUrl), false);
            } catch (error) {
                this.errorMessage = 'Could not retrieve the scan result. Please try again.';
            } finally {
                this.submitting = false;
            }
        },

        async waitForScan(url) {
            for (;;) {
                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        cache: 'no-store',
                        signal: AbortSignal.timeout(10000),
                    });
                    if (response.ok) {
                        const result = await response.json();
                        if (result.waiting_to_render === false) return result;
                        if (result.progress_step) this.scanProgress = result.progress_step;
                    } else if ([401, 403, 404, 410].includes(response.status)) {
                        break;
                    }
                } catch {
                    // Retry temporary network failures without resubmitting the scan.
                }
                await new Promise(resolve => setTimeout(resolve, 750));
            }
            throw new Error('Scan result is unavailable');
        },

        displayScan(payload, share) {
            if (this.$refs.reportContainer && typeof payload.report_html === 'string') {
                this.$refs.reportContainer.innerHTML = payload.report_html;
                Alpine.initTree(this.$refs.reportContainer);
                this.hasScanResult = true;
            }

            if (typeof payload.notice_message === 'string') {
                this.noticeMessage = payload.notice_message;
            }

            if (typeof payload.page_title === 'string' && payload.page_title !== '') {
                document.title = payload.page_title;
            }

            if (typeof payload.result_url === 'string' && payload.result_url !== '') {
                if (share && window.location.href !== payload.result_url) {
                    window.history.pushState({ launchReadiness: true }, '', payload.result_url);
                }
                if (share && payload.scan_complete !== false) {
                    this.openShareModal(payload.result_url, payload.share_target ?? '', payload.share_summary ?? {});
                }
            }
        },

        openShareModal(resultUrl, targetName = '', summary = {}) {
            this.shareResultUrl = resultUrl;
            this.shareTargetName = targetName || 'your site';
            this.shareLaunchScore = Number.isFinite(Number(summary.launch_score)) ? Number(summary.launch_score) : null;
            this.sharePassedChecks = Number(summary.passed_checks) || 0;
            this.shareWarningChecks = Number(summary.warning_checks) || 0;
            this.shareFailedChecks = Number(summary.failed_checks) || 0;
            this.shareLinkCopied = false;
            this.shareModalOpen = true;
            this.lockShareScroll();
        },

        closeShareModal() {
            this.shareModalOpen = false;
            this.unlockShareScroll();
        },

        openFixPrompt(prompt, trigger) {
            this.fixPrompt = String(prompt ?? '');
            this.fixPromptCopied = false;
            this.fixPromptTrigger = trigger;
            this.fixPromptModalOpen = true;
            this.$nextTick(() => this.$refs.fixPromptTextarea?.focus());
        },

        closeFixPrompt() {
            if (!this.fixPromptModalOpen) return;

            this.fixPromptModalOpen = false;
            this.fixPromptTrigger?.focus();
            this.fixPromptTrigger = null;
        },

        async copyFixPrompt() {
            if (!this.fixPrompt) return;

            try {
                await navigator.clipboard.writeText(this.fixPrompt);
            } catch {
                this.$refs.fixPromptTextarea?.select();
                if (!document.execCommand('copy')) return;
            }

            this.fixPromptCopied = true;
            window.setTimeout(() => { this.fixPromptCopied = false; }, 1800);
        },

        shareMessage() {
            const score = this.shareLaunchScore ?? 0;
            const passed = this.sharePassedChecks;
            const warnings = this.shareWarningChecks;
            const errors = this.shareFailedChecks;

            return `I scored ${score}/100 on ${this.shareTargetName} with ${this.toolName} (${passed} passed, ${warnings} warnings, ${errors} errors).`;
        },

        lockShareScroll() {
            if (typeof document === 'undefined') {
                return;
            }

            const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
            this.previousBodyOverflow = document.body.style.overflow;
            this.previousBodyPaddingRight = document.body.style.paddingRight;
            document.body.style.overflow = 'hidden';

            if (scrollbarWidth > 0) {
                document.body.style.paddingRight = `${scrollbarWidth}px`;
            }
        },

        unlockShareScroll() {
            if (typeof document === 'undefined') {
                return;
            }

            document.body.style.overflow = this.previousBodyOverflow || '';
            document.body.style.paddingRight = this.previousBodyPaddingRight || '';
        },

        shareOnX() {
            this.openShareWindow('https://twitter.com/intent/tweet?text=' + encodeURIComponent(this.shareMessage()) + '&url=' + encodeURIComponent(this.shareResultUrl));
        },

        shareOnReddit() {
            this.openShareWindow('https://www.reddit.com/submit?title=' + encodeURIComponent(this.shareMessage()) + '&url=' + encodeURIComponent(this.shareResultUrl));
        },

        shareOnFacebook() {
            this.openShareWindow('https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(this.shareResultUrl));
        },

        openShareWindow(url) {
            if (!url) {
                return;
            }

            window.open(url, '_blank', 'noopener,noreferrer');
        },

        async copyShareLink() {
            if (!this.shareResultUrl) {
                return;
            }

            try {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(this.shareResultUrl);
                } else {
                    const input = document.createElement('input');
                    input.value = this.shareResultUrl;
                    document.body.appendChild(input);
                    input.select();
                    document.execCommand('copy');
                    input.remove();
                }

                this.shareLinkCopied = true;
                window.setTimeout(() => {
                    this.shareLinkCopied = false;
                }, 1800);
            } catch (error) {
                console.error('Failed to copy share link:', error);
            }
        },

        viewResultPage() {
            if (!this.shareResultUrl) {
                return;
            }

            window.location.href = this.shareResultUrl;
        },
    }));

    Alpine.data('launchReadinessAuthModal', (config = {}) => ({
        signInModalOpen: Boolean(config.openOnLoad),
        intendedUrl: config.intendedUrl ?? window.location.href,
        previousBodyPaddingRight: '',

        init() {
            if (this.signInModalOpen) {
                this.lockScroll();
            }

            this.$watch('signInModalOpen', (open) => {
                if (open) {
                    this.lockScroll();
                    return;
                }

                this.unlockScroll();
            });
        },

        openSignInModal() {
            this.signInModalOpen = true;
        },

        closeSignInModal() {
            this.signInModalOpen = false;
        },

        lockScroll() {
            const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
            this.previousBodyPaddingRight = document.body.style.paddingRight;

            document.documentElement.classList.add('overflow-hidden');

            if (scrollbarWidth > 0) {
                document.body.style.paddingRight = `${scrollbarWidth}px`;
            }
        },

        unlockScroll() {
            document.documentElement.classList.remove('overflow-hidden');
            document.body.style.paddingRight = this.previousBodyPaddingRight;
        },
    }));

    Alpine.data('launchReadinessWorkspace', (config = {}) => ({
        workspaceRoot: String(config.workspaceRoot ?? '').replace(/\/$/, ''),
        navigating: false,

        init() {
            this.handlePopState = () => {
                if (this.isWorkspaceUrl(window.location.href)) {
                    this.navigate(window.location.href, { pushState: false });
                }
            };

            window.addEventListener('popstate', this.handlePopState);
        },

        destroy() {
            window.removeEventListener('popstate', this.handlePopState);
        },

        handleLinkClick(event) {
            const link = event.target.closest('a[href]');

            if (!link || !this.shouldInterceptLink(event, link)) {
                return;
            }

            event.preventDefault();
            this.navigate(link.href);
        },

        shouldInterceptLink(event, link) {
            if (event.defaultPrevented || event.button !== 0) {
                return false;
            }

            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return false;
            }

            if (link.target && link.target !== '_self') {
                return false;
            }

            if (link.hasAttribute('download')) {
                return false;
            }

            const href = link.getAttribute('href');

            if (!href || href.startsWith('#')) {
                return false;
            }

            return this.isWorkspaceUrl(link.href);
        },

        isWorkspaceUrl(url) {
            if (!this.workspaceRoot) {
                return false;
            }

            try {
                const parsed = new URL(url, window.location.origin);

                if (parsed.origin !== window.location.origin) {
                    return false;
                }

                return (
                    parsed.pathname.startsWith(`${this.workspaceRoot}/dashboard`) ||
                    parsed.pathname.startsWith(`${this.workspaceRoot}/settings`)
                );
            } catch (error) {
                return false;
            }
        },

        async navigate(url, options = {}) {
            const { pushState = true } = options;

            if (this.navigating) {
                return;
            }

            this.navigating = true;

            try {
                const response = await fetch(url, {
                    method: 'GET',
                    headers: {
                        Accept: 'text/html, application/xhtml+xml',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Launch-Readiness-Workspace': '1',
                    },
                    credentials: 'same-origin',
                });

                if (response.redirected && !this.isWorkspaceUrl(response.url)) {
                    window.location.href = response.url;
                    return;
                }

                const html = await response.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextMain = doc.querySelector('[data-workspace-main]');

                if (!nextMain || !this.$refs.workspaceMain) {
                    window.location.href = url;
                    return;
                }

                const nextSidebarNav = doc.querySelector('[data-workspace-sidebar-nav]');
                const title = doc.querySelector('title')?.textContent?.trim();
                const description = doc.querySelector('meta[name="description"]')?.getAttribute('content');
                const csrfToken = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

                if (window.Alpine?.destroyTree) {
                    window.Alpine.destroyTree(this.$refs.workspaceMain);
                }

                this.$refs.workspaceMain.innerHTML = nextMain.innerHTML;

                if (this.$refs.sidebarNav && nextSidebarNav) {
                    this.$refs.sidebarNav.innerHTML = nextSidebarNav.innerHTML;
                }

                if (title) {
                    document.title = title;
                }

                if (description) {
                    document.querySelector('meta[name="description"]')?.setAttribute('content', description);
                }

                if (csrfToken) {
                    const csrfMeta = document.querySelector('meta[name="csrf-token"]');

                    if (csrfMeta) {
                        csrfMeta.setAttribute('content', csrfToken);
                    }

                    axios.defaults.headers.common['X-CSRF-TOKEN'] = csrfToken;
                }

                if (pushState && window.location.href !== url) {
                    window.history.pushState({ launchReadinessWorkspace: true }, '', url);
                }

                window.scrollTo({ top: 0, left: 0, behavior: 'auto' });

                this.$nextTick(() => {
                    if (window.Alpine?.initTree) {
                        window.Alpine.initTree(this.$refs.workspaceMain);
                    }

                    bootstrapNavigatedPage();
                });
            } catch (error) {
                console.error('Launch readiness workspace navigation error:', error);
                window.location.href = url;
            } finally {
                this.navigating = false;
            }
        },
    }));

    Alpine.data('launchReadinessDashboard', () => ({
        selected: [],
        action: '',

        get allSelected() {
            const rowCheckboxes = Array.from(document.querySelectorAll('[value][type="checkbox"]'))
                .filter((input) => input.value && input.value !== 'on');

            return rowCheckboxes.length > 0 && rowCheckboxes.every((input) => this.selected.includes(input.value));
        },

        toggleAll(event) {
            const checked = event.target.checked;
            const rowCheckboxes = Array.from(document.querySelectorAll('[value][type="checkbox"]'))
                .filter((input) => input.value && input.value !== 'on');

            this.selected = checked ? rowCheckboxes.map((input) => input.value) : [];
        },

        toggleOne(event) {
            const { value, checked } = event.target;

            if (!value) {
                return;
            }

            if (checked) {
                if (!this.selected.includes(value)) {
                    this.selected.push(value);
                }

                return;
            }

            this.selected = this.selected.filter((item) => item !== value);
        },

        submitAction(action) {
            if (this.selected.length === 0) {
                return;
            }

            this.action = action;
            this.$refs.bulkForm?.submit();
        },
    }));
}

// Check if Alpine is already loaded (e.g., by Livewire) to avoid multiple instances
if (!window.Alpine) {
    import('alpinejs').then((Alpine) => {
        window.Alpine = Alpine.default;
        registerAlpineComponents(window.Alpine);
        window.Alpine.start();
    });
} else {
    registerAlpineComponents(window.Alpine);
}

let notificationRoot;
let notificationApp;

async function mountNotificationBell() {
    const root = document.getElementById('notification-bell-app');
    if (root === notificationRoot) return;
    notificationApp?.unmount();
    notificationApp = null;
    notificationRoot = root;
    if (!root) return;

    const [{ default: NotificationBell }, { createApp }] = await Promise.all([
        import('./components/NotificationBell.vue'), import('vue'),
    ]);
    if (root !== notificationRoot || !root.isConnected) return;
    notificationApp = createApp({});
    notificationApp.component('notification-bell', NotificationBell);
    notificationApp.mount(root);
}

mountNotificationBell();

if (document.getElementById('product-submit-app')) {
    import('./components/ProductSubmit.vue').then((ProductSubmit) => {
        import('vue').then(({ createApp }) => {
            const app = createApp(ProductSubmit.default);
            app.mount('#product-submit-app');
        });
    });
}

if (document.getElementById('user-dropdown-app')) {
    const el = document.getElementById('user-dropdown-app');
    import('./components/UserDropdown.vue').then((UserDropdown) => {
        import('vue').then(({ createApp }) => {
            const userDropdownApp = createApp(UserDropdown.default, {
                user: JSON.parse(el.dataset.user),
                isAdmin: el.dataset.isAdmin === 'true',
            });
            userDropdownApp.mount('#user-dropdown-app');
        });
    });
}

// Mount mobile notification bell
if (document.getElementById('mobile-notification-bell-app')) {
    import('./components/NotificationBell.vue').then((NotificationBell) => {
        import('vue').then(({ createApp }) => {
            const mobileNotificationApp = createApp({});
            mobileNotificationApp.component('notification-bell', NotificationBell.default);
            mobileNotificationApp.mount('#mobile-notification-bell-app');
        });
    });
}

const prefetchedProductUrls = new Set();

function prefetchProductPage(url) {
    if (!url || prefetchedProductUrls.has(url)) {
        return;
    }

    prefetchedProductUrls.add(url);

    const link = document.createElement('link');
    link.rel = 'prefetch';
    link.as = 'document';
    link.href = url;
    document.head.appendChild(link);
}

function isPrefetchableProductLink(anchor) {
    if (!(anchor instanceof HTMLAnchorElement) || !anchor.href) {
        return false;
    }

    if (anchor.hasAttribute('wire:navigate') || anchor.hasAttribute('wire:navigate.hover')) {
        return false;
    }

    const url = new URL(anchor.href, window.location.origin);

    return url.origin === window.location.origin
        && url.pathname.startsWith('/product/')
        && !url.search
        && !url.hash;
}

function warmProductPageNavigation() {
    const handleIntent = (event) => {
        const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;

        if (anchor && isPrefetchableProductLink(anchor)) {
            prefetchProductPage(anchor.href);
        }
    };

    document.addEventListener('mouseover', handleIntent, { passive: true });
    document.addEventListener('focusin', handleIntent);
    document.addEventListener('touchstart', handleIntent, { passive: true });
}

warmProductPageNavigation();

const seenProductImpressions = new Set();
const pendingProductImpressions = new Map();
let productImpressionFlushTimer = null;

function scheduleProductImpressionFlush() {
    if (productImpressionFlushTimer) {
        return;
    }

    productImpressionFlushTimer = window.setTimeout(() => {
        flushProductImpressions();
    }, 500);
}

function queueProductImpression(productId, surface) {
    if (!productId || !surface) {
        return;
    }

    const key = `${surface}:${productId}`;

    if (seenProductImpressions.has(key)) {
        return;
    }

    seenProductImpressions.add(key);

    if (!pendingProductImpressions.has(surface)) {
        pendingProductImpressions.set(surface, new Set());
    }

    pendingProductImpressions.get(surface).add(Number(productId));
    scheduleProductImpressionFlush();
}

function flushProductImpressions() {
    if (productImpressionFlushTimer) {
        window.clearTimeout(productImpressionFlushTimer);
        productImpressionFlushTimer = null;
    }

    if (pendingProductImpressions.size === 0) {
        return;
    }

    const payloads = Array.from(pendingProductImpressions.entries()).map(([surface, productIds]) => ({
        surface,
        products: Array.from(productIds),
    }));

    pendingProductImpressions.clear();

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

    payloads.forEach(({ surface, products }) => {
        fetch('/api/impressions', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                surface,
                products,
            }),
            credentials: 'same-origin',
            keepalive: true,
        }).catch((error) => {
            console.error('Failed to record product impressions:', error);
        });
    });
}

function trackVisibleProductCards() {
    const cards = document.querySelectorAll('[data-track-impression="true"][data-product-id][data-impression-surface]');

    if (!cards.length || !('IntersectionObserver' in window)) {
        return;
    }

    const visibilityTimers = new WeakMap();
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            const element = entry.target;

            if (entry.isIntersecting && entry.intersectionRatio >= 0.6) {
                if (visibilityTimers.has(element)) {
                    return;
                }

                const timer = window.setTimeout(() => {
                    queueProductImpression(
                        element.dataset.productId,
                        element.dataset.impressionSurface
                    );
                    observer.unobserve(element);
                    visibilityTimers.delete(element);
                }, 800);

                visibilityTimers.set(element, timer);
            } else if (visibilityTimers.has(element)) {
                window.clearTimeout(visibilityTimers.get(element));
                visibilityTimers.delete(element);
            }
        });
    }, {
        threshold: [0.6],
    });

    cards.forEach((card) => observer.observe(card));
}

function trackProductDetailView() {
    const detailMetrics = document.getElementById('product-detail-metrics');

    if (!detailMetrics?.dataset?.productId) {
        return;
    }

    const sendDetailView = () => {
        if (document.visibilityState !== 'visible') {
            return;
        }

        window.setTimeout(() => {
            if (document.visibilityState === 'visible') {
                queueProductImpression(detailMetrics.dataset.productId, 'product_detail');
            }
        }, 1200);
    };

    if (document.visibilityState === 'visible') {
        sendDetailView();
        return;
    }

    const handleVisibility = () => {
        if (document.visibilityState === 'visible') {
            sendDetailView();
            document.removeEventListener('visibilitychange', handleVisibility);
        }
    };

    document.addEventListener('visibilitychange', handleVisibility);
}

function bootstrapNavigatedPage() {
    trackVisibleProductCards();
    trackProductDetailView();
}

// Mount mobile user dropdown
if (document.getElementById('mobile-user-dropdown-app')) {
    const el = document.getElementById('mobile-user-dropdown-app');
    import('./components/UserDropdown.vue').then((UserDropdown) => {
        import('vue').then(({ createApp }) => {
            const mobileUserDropdownApp = createApp(UserDropdown.default, {
                user: JSON.parse(el.dataset.user),
                isAdmin: el.dataset.isAdmin === 'true',
            });
            mobileUserDropdownApp.mount('#mobile-user-dropdown-app');
        });
    });
}


// Register the TodoList component globally
if (document.getElementById('todo-app-container')) {
    import('./components/TodoList.vue').then((TodoList) => {
        import('vue').then(({ createApp }) => {
            const todoApp = createApp({
                components: {
                    TodoList: TodoList.default
                }
            });
            todoApp.mount('#todo-app-container');
        });
    });
}

// Mount the DynamicChecklist component to the checklist container
if (document.getElementById('checklist-container')) {
    import('./components/DynamicChecklist.vue').then((DynamicChecklist) => {
        import('vue').then(({ createApp }) => {
            const checklistApp = createApp(DynamicChecklist.default);
            checklistApp.mount('#checklist-container');
        });
    });
}

if (document.querySelector('[data-article-editor-root]')) {
    import('./article-editor').then(({ initArticleEditors }) => {
        initArticleEditors();
    });
}

// Make Datepicker available globally for inline scripts

document.addEventListener('DOMContentLoaded', () => {
    initializeSiteHeaderOffset();
    const authSyncEvent = document.body?.dataset?.authSyncEvent;

    if (authSyncEvent) {
        publishAuthSyncEvent(authSyncEvent);
    }

    console.log('[app.js] DOMContentLoaded: Flowbite, Alpine initialized. Main script logic follows.');
    bootstrapNavigatedPage();

    // Inline loader logic for "Add your product" buttons (only run if buttons exist)
    const addProductButtons = [
        document.getElementById('addProductBtnDesktop'),
        document.getElementById('addProductBtnMobile')
    ].filter(btn => btn !== null); // Filter out nulls if a button isn't found
    console.log('[app.js] addProductButtons found:', addProductButtons);

    if (addProductButtons.length > 0) {
        function showButtonLoader(buttonElement) {
            console.log('[app.js] showButtonLoader called for button:', buttonElement);
            const textElement = buttonElement.querySelector('.button-text');
            const loaderElement = buttonElement.querySelector('.button-loader');
            console.log('[app.js] textElement:', textElement);
            console.log('[app.js] loaderElement:', loaderElement);

            if (textElement && loaderElement) {
                // Get current dimensions before hiding text
                const currentWidth = buttonElement.offsetWidth;
                const currentHeight = buttonElement.offsetHeight;
                console.log(`[app.js] Button current dimensions: ${currentWidth}x${currentHeight}`);

                // Apply fixed dimensions
                buttonElement.style.width = `${currentWidth}px`;
                buttonElement.style.height = `${currentHeight}px`;

                textElement.classList.add('hidden');
                loaderElement.classList.remove('hidden');
                console.log('[app.js] Loader shown, text hidden for button:', buttonElement.id);
                // buttonElement.disabled = true; // Optionally disable button
            } else {
                console.warn('[app.js] Could not find text or loader element inside button:', buttonElement.id);
            }
        }

        function resetButtonState(buttonElement) {
            console.log('[app.js] resetButtonState called for button:', buttonElement);
            const textElement = buttonElement.querySelector('.button-text');
            const loaderElement = buttonElement.querySelector('.button-loader');

            if (textElement && loaderElement) {
                textElement.classList.remove('hidden');
                loaderElement.classList.add('hidden');

                // Clear fixed dimensions
                buttonElement.style.width = '';
                buttonElement.style.height = '';
                console.log('[app.js] Button state reset for:', buttonElement.id);
                // buttonElement.disabled = false; // Re-enable if disabled
            } else {
                console.warn('[app.js] Could not find text or loader element to reset state for button:', buttonElement.id);
            }
        }

        addProductButtons.forEach(button => {
            console.log('[app.js] Attaching click listener to button:', button.id);
            button.addEventListener('click', function (event) {
                console.log('[app.js] Clicked button:', this.id);
                // Don't prevent default if it's a link, let it navigate.
                // The loader will show during the brief period before navigation.
                showButtonLoader(this);
                // If this were an AJAX action, you'd call resetButtonState in the callback.
            });
        });

        // Reset button states on page show (e.g., after back navigation)
        window.addEventListener('pageshow', function (event) {
            console.log('[app.js] pageshow event triggered.');
            addProductButtons.forEach(button => {
                // Add a small delay to ensure the reset doesn't interfere with
                // the loader showing if the navigation was extremely fast.
                setTimeout(() => {
                    resetButtonState(button);
                }, 50);
            });
        });
    } else {
        console.log('[app.js] No "Add Product" buttons found to attach listeners. This is expected on some pages.');
    }
    console.log('[app.js] Inline button loader setup complete.');


});

document.addEventListener('livewire:navigated', () => {
    mountNotificationBell();
    initializeSiteHeaderOffset();
    bootstrapNavigatedPage();
});

window.addEventListener('load', syncSiteHeaderOffset);
window.addEventListener('resize', syncSiteHeaderOffset);

import "./admin-product-approvals";
