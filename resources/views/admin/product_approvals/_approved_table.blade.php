<section id="approved-products" data-approval-table class="approval-panel approval-catalog scroll-mt-6" aria-label="Product approval list">
    <div class="approval-list-pane">
        <form method="GET" action="{{ route('admin.product-approvals.index') }}#approved-products" class="approval-filters">
            <label><span class="sr-only">Product status</span><select name="status" onchange="this.form.requestSubmit()">
                @foreach(['' => 'Any status', 'scheduled' => 'Scheduled', 'shown' => 'Published', 'failed_badge' => 'Failed badge'] as $value => $label)
                    <option value="{{ $value }}" @selected(($status ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
            <label><span class="sr-only">Submitted by</span><select name="submitter_type" aria-label="Submitted by" onchange="this.form.requestSubmit()">
                <option value="" @selected($submitterType === '')>All submitters</option>
                <option value="admin" @selected($submitterType === 'admin')>Admin users</option>
                <option value="non_admin" @selected($submitterType === 'non_admin')>Non-admin users</option>
            </select></label>
            @if($status === 'scheduled')
                <details class="approval-date-filter" @if($scheduledDateInvalid) open @endif>
                    <summary>
                        <x-admin.approval-icon name="calendar" width="16" height="16" />
                        <span>Publish date · {{ $scheduledDate?->format('M j, Y') ?? 'Any date' }}</span>
                        <x-admin.approval-icon name="chevron-down" width="14" height="14" />
                    </summary>
                    <div class="approval-date-filter-panel">
                        <label for="approval-scheduled-date">Publish date (UTC)</label>
                        <div class="approval-date-filter-actions">
                            <input id="approval-scheduled-date" type="date" name="scheduled_date"
                                value="{{ $scheduledDate?->format('Y-m-d') }}"
                                @if($scheduledDateInvalid) aria-invalid="true" aria-describedby="approval-date-error" @endif>
                            <a href="{{ route('admin.product-approvals.index', request()->except(['page', 'scheduled_date'])) }}#approved-products">Clear</a>
                            <button type="submit">Apply</button>
                        </div>
                        @if($scheduledDateInvalid)
                            <p id="approval-date-error" role="alert" class="mt-2 text-xs text-red-700">Choose a valid publish date.</p>
                        @endif
                    </div>
                </details>
            @endif
            <div class="approval-sort-controls">
                <label><span class="sr-only">Sort by</span><select name="sort_by" onchange="this.form.requestSubmit()">
                    @foreach(['published_at' => 'Publish date', 'created_at' => 'Created date', 'name' => 'Name', 'id' => 'Product ID'] as $key => $label)
                        <option value="{{ $key }}" @selected($sortBy === $key)>Sort by {{ $label }}</option>
                    @endforeach
                </select></label>
                <label><span class="sr-only">Sort direction</span><select name="sort_direction" onchange="this.form.requestSubmit()"><option value="desc" @selected($sortDirection === 'desc')>Latest first</option><option value="asc" @selected($sortDirection === 'asc')>Earliest first</option></select></label>
            </div>
            <div class="approval-search">
                <x-admin.approval-icon name="search" width="18" height="18" />
                <input aria-label="Search products or submitters" type="search" name="search" value="{{ $search }}" placeholder="Search products or submitters">
                <button type="submit">Search</button>
            </div>
            <label class="approval-rows-control">Rows <select name="per_page" onchange="this.form.requestSubmit()">@foreach($pageSizes as $size)<option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>@endforeach</select></label>
            <label class="approval-density-control"><span class="sr-only">Table density</span><select data-density aria-label="Table density"><option value="compact">Compact</option><option value="comfortable">Comfortable</option></select></label>
        </form>
        <p class="approval-table-count">{{ $approvedProducts->firstItem() ?? 0 }}–{{ $approvedProducts->lastItem() ?? 0 }} of {{ number_format($approvedProducts->total()) }} products</p>
        <div class="approval-table-scroll">
            <table class="approval-products-table">
                <colgroup><col class="approval-col-product"><col class="approval-col-submitter"><col class="approval-col-status"><col class="approval-col-date"><col class="approval-col-badge"><col class="approval-col-actions"></colgroup>
                <thead><tr>
                    <th scope="col"><div class="approval-product-heading"><input type="checkbox" data-select-page aria-label="Select all products on this page">Product</div></th>
                    @foreach(['Submitter', 'Status', 'Publish date', 'Badge', ''] as $heading)<th scope="col">{{ $heading }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @forelse($approvedProducts as $product)
                        @include('admin.product_approvals._table_row')
                    @empty
                        <tr><td colspan="6" class="approval-empty">No products match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($approvedProducts->hasPages())
            <footer class="approval-table-footer">
                {{ $approvedProducts->withQueryString()->fragment('approved-products')->onEachSide(1)->links('admin.product_approvals.pagination') }}
            </footer>
        @endif
        <p data-approval-logo-error role="alert" class="mt-2 text-sm text-red-700" hidden></p>
    </div>
    @if($approvedProducts->isNotEmpty())
        <button type="button" class="approval-detail-backdrop" data-detail-close aria-label="Close product details"></button>
        <aside class="approval-detail" data-product-detail aria-label="Product details">
            @foreach($approvedProducts as $product)
                @include('admin.product_approvals._details', ['initial' => $loop->first])
            @endforeach
        </aside>
    @endif
    <form method="POST" action="{{ route('admin.product-approvals.bulk-manage') }}" data-bulk-form
        class="approval-bulk fixed bottom-6 left-1/2 -translate-x-1/2 z-40 flex items-center gap-2 sm:gap-3 rounded-2xl border border-slate-200/90 bg-white/95 px-3 py-2 sm:px-4 sm:py-2.5 shadow-2xl shadow-slate-900/15 backdrop-blur-md transition-all duration-300 ease-out translate-y-24 opacity-0 pointer-events-none"
        aria-hidden="true" inert>
        @csrf
        <div class="flex items-center gap-2">
            <span class="inline-flex h-2 w-2 rounded-full bg-sky-500 animate-pulse"></span>
            <span data-selection-count class="text-xs font-semibold text-slate-800 whitespace-nowrap" aria-live="polite">0 selected</span>
        </div>

        <span class="h-4 w-px bg-slate-200"></span>

        <div data-selected-inputs></div>

        <button type="submit" formaction="{{ route('admin.product-approvals.publish-scheduled-now') }}" name="publish_scope" value="selected"
            class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white shadow-xs hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-1 disabled:opacity-40 disabled:cursor-not-allowed transition whitespace-nowrap">
            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12l4 4L19 6" />
            </svg>
            <span>Publish selected</span>
        </button>

        <button type="button" data-bulk-reschedule
            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 hover:border-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-500 transition whitespace-nowrap">
            <svg class="h-3.5 w-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            </svg>
            <span>Reschedule</span>
        </button>

        <button type="button" data-bulk-disapprove
            class="inline-flex h-8 items-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 hover:text-rose-700 transition focus:outline-none whitespace-nowrap">
            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
            </svg>
            <span>Disapprove</span>
        </button>

        <button type="button" data-clear-selection
            title="Clear selection" aria-label="Clear selection"
            class="inline-flex h-8 w-8 items-center justify-center rounded-lg p-0 text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
            <span class="sr-only">Clear selection</span>
        </button>
    </form>
    <form method="POST" action="{{ route('admin.product-approvals.publish-scheduled-now') }}" class="approval-publish-all">
        @csrf
        <button name="publish_scope" value="all" class="text-xs font-medium text-slate-600 hover:underline" onclick="return confirm('Publish all scheduled products immediately?')">Publish all scheduled now</button>
    </form>
    <dialog aria-labelledby="approval-confirm-title" aria-describedby="approval-confirm-description" data-confirm-dialog class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 text-slate-900 shadow-xl backdrop:bg-slate-950/60">
        <h2 id="approval-confirm-title" class="text-lg font-semibold">Disapprove products?</h2>
        <p id="approval-confirm-description" data-confirm-description class="mt-2 text-sm text-slate-600"></p>
        <div class="mt-6 flex justify-end gap-3"><button type="button" data-dialog-cancel class="rounded-lg border border-slate-300 px-4 py-2">Cancel</button><button type="button" data-dialog-confirm class="rounded-lg bg-red-600 px-4 py-2 font-medium text-white hover:bg-red-700">Disapprove</button></div>
    </dialog>
    <dialog aria-labelledby="approval-reschedule-title" data-reschedule-dialog class="w-full max-w-md rounded-xl bg-white p-6 text-slate-900 shadow-xl backdrop:bg-slate-950/60">
        <form data-reschedule-dialog-form>
            <h2 id="approval-reschedule-title" class="text-lg font-semibold">Reschedule selected products</h2>
            <label class="mt-4 block text-sm">Publish date (UTC)<input name="date" type="date" required class="mt-2 w-full rounded-lg border-slate-300 bg-transparent"></label>
            <p class="mt-2 text-sm text-slate-600">Uses the configured launch time. Due dates publish immediately.</p>
            <div class="mt-6 flex justify-end gap-3"><button type="button" data-reschedule-cancel class="rounded-lg border px-4 py-2">Cancel</button><button class="rounded-lg bg-indigo-600 px-4 py-2 text-white">Reschedule</button></div>
        </form>
    </dialog>
    <div id="approval-tooltip" data-approval-tooltip role="tooltip" class="pointer-events-none fixed z-50 max-w-sm whitespace-pre-line break-words rounded-lg bg-slate-900 px-3 py-2 text-xs leading-5 text-white shadow-xl" hidden></div>
    <div data-approval-logo-picker hidden></div>
</section>
