<?php

namespace App\Http\Controllers\Admin;

use App\Services\LaunchCapacity;
use App\Events\ProductApproved;
use App\Http\Controllers\Controller;
use App\Models\Product; // Added for type hinting if needed, though Product model has user relationship
use App\Models\User;
use App\Services\BadgeVerificationManager; // Added event
use App\Support\CategoryTypeRegistry; // Added for logging
use App\Support\ProductMediaSeo; // Added for file operations
use App\Support\ProductPublishSchedule; // Added for string operations
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProductApprovalController extends Controller
{
    public function index(Request $request)
    {
        $badgeNotifications = $request->user()->notifications()
            ->where('type', \App\Notifications\BadgeVerificationFailed::class)
            ->paginate(10, ['*'], 'badge_page')
            ->withQueryString()
            ->fragment('badge-notifications');

        $status = $request->string('status')->toString();
        if (! in_array($status, ['pending', 'scheduled', 'shown', 'failed_badge'], true)) {
            $status = null;
        }

        $pendingProducts = Product::with([
            'user',
            'categories.types',
            'customCategorySubmissions' => fn ($query) => $query->where('status', 'pending')->orderBy('id'),
        ])
            ->withCount([
                'customCategorySubmissions as pending_custom_category_submissions_count' => fn ($query) => $query->where('status', 'pending'),
            ])
            ->where('approved', false)
            ->orderByDesc('id')
            ->get();
        if (! $request->has('status') && $pendingProducts->isNotEmpty()) {
            $status = 'pending';
        }

        $scheduledProductsCount = Product::readyForScheduledPublication()->count();
        $shownProductsCount = Product::where('approved', true)
            ->where('is_published', true)
            ->count();
        $failedBadgeProductsCount = Product::where('approved', true)
            ->where('submission_type', 'badge')
            ->where('badge_verified', false)
            ->where('badge_consecutive_failures', '>', 0)
            ->count();

        // Approved Products Logic
        $weeklyLimit = $status === 'scheduled' ? LaunchCapacity::limit() : 0;
        $defaultPerPage = $weeklyLimit > 0 ? $weeklyLimit : 20;
        $pageSizes = array_unique([20, 50, 100, $defaultPerPage]);
        sort($pageSizes, SORT_NUMERIC);

        $perPage = (int) $request->input('per_page', $defaultPerPage);
        if (! in_array($perPage, $pageSizes, true)) {
            $perPage = $defaultPerPage;
        }
        $search = trim((string) $request->input('search', ''));
        $submitterType = $request->string('submitter_type', 'non_admin')->toString();
        if (! in_array($submitterType, ['', 'admin', 'non_admin'], true)) {
            $submitterType = 'non_admin';
        }
        $sortBy = $request->input('sort_by', 'created_at');
        $sortDirection = $request->input('sort_direction', 'desc'); // Default sort direction

        $validSortColumns = ['name', 'published_at', 'created_at', 'id'];
        if (! in_array($sortBy, $validSortColumns)) {
            $sortBy = 'created_at';
        }
        if (! in_array($sortDirection, ['asc', 'desc'])) {
            $sortDirection = 'desc';
        }

        $approvedProductsQuery = Product::with(['user.roles', 'categories'])
            ->withMax('badgeVerificationAttempts', 'checked_at')
            ->where('approved', true)
            ->where(function ($query) {
                $query->where('is_published', true)
                    ->orWhere(function ($query) {
                        $query->where('is_published', false)
                            ->whereNotNull('published_at');
                    });
            });

        $scheduledDate = null;
        $scheduledDateInvalid = false;
        if ($status === 'scheduled') {
            $approvedProductsQuery->readyForScheduledPublication();
            $date = $request->input('scheduled_date');
            if ($date !== null && $date !== '') {
                $scheduledDateInvalid = Validator::make(
                    ['scheduled_date' => $date],
                    ['scheduled_date' => 'date_format:Y-m-d'],
                )->fails();

                if (! $scheduledDateInvalid) {
                    $scheduledDate = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'UTC');
                    $approvedProductsQuery->where('published_at', '>=', $scheduledDate)
                        ->where('published_at', '<', $scheduledDate->addDay());
                }
            }
        } elseif ($status === 'shown') {
            $approvedProductsQuery->where('is_published', true);
        }

        if ($status === 'failed_badge') {
            $approvedProductsQuery->where('submission_type', 'badge')->where('badge_verified', false)
                ->where('badge_consecutive_failures', '>', 0);
        }

        if ($search !== '') {
            $approvedProductsQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('tagline', 'like', '%'.$search.'%')
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
            });
        }

        $approvedProductsQuery->submittedByRole($submitterType);

        // Handle cases where published_at might be null for sorting
        if ($sortBy === 'published_at') {
            $approvedProductsQuery->orderByRaw(
                "CASE WHEN published_at IS NULL THEN 1 ELSE 0 END {$sortDirection}, published_at {$sortDirection}"
            );
        } else {
            $approvedProductsQuery->orderBy($sortBy, $sortDirection);
        }

        $approvedProducts = $approvedProductsQuery->paginate($perPage)->withQueryString();

        $settings = ['product_publish_time' => '07:00']; // Default value
        $fileContents = Storage::get('settings.json');
        if ($fileContents) {
            $decodedSettings = json_decode($fileContents, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decodedSettings)) {
                $settings = array_merge($settings, $decodedSettings);
            } else {
                Log::warning('ProductApprovalController: settings.json exists but is invalid JSON or not an array. Using default settings.');
            }
        } else {
            Log::info('ProductApprovalController: settings.json not found. Using default settings.');
        }

        return view('admin.product_approvals.index', compact(
            'badgeNotifications',
            'pendingProducts',
            'approvedProducts',
            'perPage',
            'pageSizes',
            'sortBy',
            'sortDirection',
            'settings',
            'scheduledProductsCount',
            'shownProductsCount',
            'failedBadgeProductsCount',
            'scheduledDate',
            'scheduledDateInvalid',
            'status',
            'search',
            'submitterType'
        ));
    }

    public function approve(Request $request, Product $product)
    {
        if ($product->customCategorySubmissions()->where('status', 'pending')->exists()) {
            return back()->with('error', 'Resolve all custom categories before publishing or scheduling this product.');
        }

        if ($request->filled('primary_use_case_id')) {
            $product->primary_use_case_id = $request->validate([
                'primary_use_case_id' => ['integer', \Illuminate\Validation\Rule::in($product->useCases()->modelKeys())],
            ])['primary_use_case_id'];
        }

        $publishOption = $request->input('publish_option', 'specific_date'); // Default to specific_date

        switch ($publishOption) {
            case 'specific_date':
                $publishDate = $request->input('published_at');
                if (! empty($publishDate)) {
                    try {
                        $parsedDate = ProductPublishSchedule::forDate($publishDate);
                        $product->published_at = $parsedDate;

                        // If the selected date is today or in the past, publish immediately
                        if ($parsedDate->lte(now()->utc()->startOfDay())) {
                            $product->is_published = true;
                        } else {
                            // Otherwise, schedule for the future
                            $product->is_published = false;
                        }
                    } catch (\Exception $e) {
                        // Fallback to immediate publish if date parsing fails
                        Log::error("ProductApprovalController: Failed to parse published_at date '{$publishDate}'. Error: {$e->getMessage()}. Publishing immediately.");
                        $product->published_at = now()->utc();
                        $product->is_published = true;
                    }
                } else {
                    // If no specific date is provided (e.g., field was empty), publish immediately
                    Log::info('ProductApprovalController: No published_at date provided. Publishing immediately.');
                    $product->published_at = now()->utc();
                    $product->is_published = true;
                }
                break;
            case 'now':
                $product->published_at = now()->utc();
                $product->is_published = true;
                break;
            case 'next_launch':
                $now = now()->utc();
                $nextLaunch = ProductPublishSchedule::nextLaunchTime($now);
                $product->published_at = $nextLaunch;
                $product->is_published = false;
                break;
        }

        // Handle custom category submissions if any
        $pendingCustomSubmissions = $product->customCategorySubmissions()->where('status', 'pending')->get();
        foreach ($pendingCustomSubmissions as $submission) {
            // Check if there's a decision for this submission in the request
            $decisionKey = 'custom_category_'.$submission->id;
            if ($request->has($decisionKey)) {
                $decision = $request->input($decisionKey);
                if ($decision === 'approve') {
                    $slug = $request->input('custom_category_'.$submission->id.'_slug') ?: \Illuminate\Support\Str::slug($submission->name);
                    $description = $request->input('custom_category_'.$submission->id.'_description') ?? $submission->name;
                    $metaDescription = $request->input('custom_category_'.$submission->id.'_meta_description') ?? $submission->name;

                    $this->persistCustomSubmission($product, $submission, $slug, $description, $metaDescription);
                } elseif ($decision === 'reject') {
                    $submission->update(['status' => 'rejected']);
                }
            } else {
                // If no decision was made, leave it as pending for later review
                // (do nothing - submission stays 'pending')
            }
        }

        $this->saveApprovedProduct($product);

        // Clear homepage-related caches when a product is approved and published
        if ($product->is_published && $product->published_at) {
            // Clear the specific cache keys that would be affected by a new product
            \Illuminate\Support\Facades\Cache::forget('promoted_products_homepage');
            \Illuminate\Support\Facades\Cache::forget('all_categories_homepage');
            \Illuminate\Support\Facades\Cache::forget('all_types_homepage');
            \Illuminate\Support\Facades\Cache::forget('active_weeks_homepage');
            \Illuminate\Support\Facades\Cache::forget('all_categories');

            // Clear the general product list cache for this week and date to ensure new products appear
            $generalProductListCacheKey = 'product_list_week_'.$product->published_at->year.'_'.$product->published_at->weekOfYear.'_'.now()->toDateString();
            \Illuminate\Support\Facades\Cache::forget($generalProductListCacheKey);
        }

        if ($product->user) {
            Log::info("ProductApprovalController: Approving product ID {$product->id} for user ID {$product->user->id}. Dispatching ProductApproved event.");
            $shouldSendEmail = $product->user_id !== $request->user()?->id;
            event(new ProductApproved($product, $product->user, $shouldSendEmail));
        } else {
            Log::warning("ProductApprovalController: Product ID {$product->id} has no associated user. Cannot dispatch ProductApproved event.");
        }

        return back()->with('success', 'Product approved.');
    }

    public function disapprove(Product $product)
    {
        $product->approved = false;
        $product->save();

        $this->clearPublishedProductCaches([$product]);

        return back()->with('success', 'Product disapproved.');
    }

    public function bulkApprove(Request $request)
    {
        $productIds = $request->input('products', []);
        $bulkPublishDate = $request->input('bulk_published_at');

        if (! empty($productIds)) {
            $approvedCount = 0;
            $weeksToClear = []; // Track weeks that need cache clearing

            foreach ($productIds as $id) {
                $product = Product::find($id);
                if ($product) {
                    if ($product->customCategorySubmissions()->where('status', 'pending')->exists()) {
                        continue;
                    }

                    if (! empty($bulkPublishDate)) {
                        try {
                            $product->published_at = ProductPublishSchedule::forDate($bulkPublishDate);
                            $product->is_published = false; // Scheduled
                        } catch (\Exception $e) {
                            $product->published_at = now()->utc();
                            $product->is_published = true; // Publish now on error
                        }
                    } else {
                        $product->published_at = now()->utc();
                        $product->is_published = true; // Publish now if no date
                    }
                    $this->saveApprovedProduct($product);

                    // Collect weeks that need cache clearing
                    if ($product->is_published && $product->published_at) {
                        $weekKey = $product->published_at->year.'_'.$product->published_at->weekOfYear;
                        $weeksToClear[$weekKey] = true;
                    }

                    // Dispatch event
                    if ($product->user) { // Ensure product has an associated user
                        Log::info("ProductApprovalController (Bulk): Approving product ID {$product->id} for user ID {$product->user->id}. Dispatching ProductApproved event.");
                        $shouldSendEmail = $product->user_id !== $request->user()?->id;
                        event(new ProductApproved($product, $product->user, $shouldSendEmail));
                    } else {
                        Log::warning("ProductApprovalController (Bulk): Product ID {$product->id} has no associated user. Cannot dispatch ProductApproved event.");
                    }
                    $approvedCount++;
                }
            }

            // Clear caches for affected weeks after all products are processed
            if (! empty($weeksToClear)) {
                \Illuminate\Support\Facades\Cache::forget('promoted_products_homepage');
                \Illuminate\Support\Facades\Cache::forget('all_categories_homepage');
                \Illuminate\Support\Facades\Cache::forget('all_types_homepage');
                \Illuminate\Support\Facades\Cache::forget('active_weeks_homepage');
                \Illuminate\Support\Facades\Cache::forget('all_categories');

                // Clear the general product list cache for each affected week
                foreach (array_keys($weeksToClear) as $weekKey) {
                    $generalProductListCacheKey = 'product_list_week_'.$weekKey.'_'.now()->toDateString();
                    \Illuminate\Support\Facades\Cache::forget($generalProductListCacheKey);
                }
            }

            if ($approvedCount > 0) {
                return back()->with('success', $approvedCount.' product(s) approved.');
            }
        }

        return back()->with('success', 'No products selected or found for approval.');
    }

    public function publishScheduledNow(Request $request, BadgeVerificationManager $badgeVerification)
    {
        $scope = $request->input('publish_scope', 'selected');

        $scheduledProductsQuery = Product::where('approved', true)
            ->where('is_published', false)
            ->whereNotNull('published_at');

        if ($scope !== 'all') {
            $productIds = collect($request->input('products', []))
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if ($productIds->isEmpty()) {
                return back()->with('error', 'Select at least one scheduled product to publish immediately.');
            }

            $scheduledProductsQuery->whereIn('id', $productIds);
        }

        $products = $scheduledProductsQuery->get();

        if ($products->isEmpty()) {
            return back()->with('error', 'No matching scheduled products were found.');
        }

        $oldWeekKeys = $products
            ->filter(fn (Product $product) => $product->published_at)
            ->map(fn (Product $product) => $product->published_at->year.'_'.$product->published_at->weekOfYear)
            ->unique()
            ->values()
            ->all();

        $publishTimestamp = now()->utc();

        $publishedProducts = collect();
        $badgeFailures = 0;
        foreach ($products as $product) {
            if ($product->submission_type === 'badge') {
                $verification = $badgeVerification->verify($product, 'pre_publish_manual', $request->user(), $request->ip());
                if (! $verification['verified']) {
                    $badgeFailures++;
                }
            }

            $product->published_at = $publishTimestamp->copy();
            $product->is_published = true;
            $this->saveLaunch($product);
            $publishedProducts->push($product);
        }

        $this->clearPublishedProductCaches($publishedProducts, $oldWeekKeys);

        $message = sprintf('%d scheduled product(s) published immediately.', $publishedProducts->count());
        if ($badgeFailures > 0) {
            $message .= sprintf(' %d badge product(s) published despite failed verification.', $badgeFailures);
        }

        return back()->with($publishedProducts->isNotEmpty() ? 'success' : 'error', $message);
    }

    public function updatePublishDate(Request $request, Product $product, BadgeVerificationManager $badgeVerification)
    {
        abort_unless($product->approved, 404);

        $validated = $request->validate([
            'published_at' => ['required', 'date_format:Y-m-d'],
        ]);

        if ($product->customCategorySubmissions()->where('status', 'pending')->exists()) {
            return back()->with('error', 'Resolve all custom categories before publishing or scheduling this product.');
        }

        if (! $this->applyPublishDate($request, $product, $validated['published_at'], $badgeVerification)) {
            return back()->with('error', 'Product publication blocked after failed badge verification.');
        }

        return back()->with('success', $product->is_published ? 'Publish date updated. Product is published.' : 'Publish date updated. Product is scheduled.');
    }

    public function bulkManage(Request $request, BadgeVerificationManager $badgeVerification)
    {
        $validated = $request->validate([
            'products' => ['required', 'array', 'min:1', 'max:100'],
            'products.*' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'action' => ['required', 'in:reschedule,disapprove'],
            'published_at' => ['required_if:action,reschedule', 'nullable', 'date_format:Y-m-d'],
        ]);

        $products = Product::where('approved', true)->whereIn('id', $validated['products'])->get();
        $changed = 0;
        foreach ($products as $product) {
            if ($validated['action'] === 'disapprove') {
                $product->update(['approved' => false]);
                $this->clearPublishedProductCaches([$product]);
                $changed++;
            } elseif (! $product->customCategorySubmissions()->where('status', 'pending')->exists()
                && $this->applyPublishDate($request, $product, $validated['published_at'], $badgeVerification)) {
                $changed++;
            }
        }

        $skipped = count($validated['products']) - $changed;

        return back()->with($changed ? 'success' : 'error', "{$changed} product(s) updated. {$skipped} skipped.");
    }

    private function applyPublishDate(Request $request, Product $product, string $date, BadgeVerificationManager $badgeVerification): bool
    {
        $publishDate = ProductPublishSchedule::forDate($date);
        $publishNow = $publishDate->lte(now()->utc());

        if ($publishNow && ! $product->is_published && $product->submission_type === 'badge') {
            $badgeVerification->verify($product, 'pre_publish_manual', $request->user(), $request->ip());
        }

        $oldWeekKeys = $product->published_at
            ? [$product->published_at->year.'_'.$product->published_at->weekOfYear]
            : [];
        $product->published_at = $publishDate;
        $product->is_published = $publishNow;
        $this->saveLaunch($product);
        $this->clearPublishedProductCaches([$product], $oldWeekKeys);

        return true;
    }

    public function pendingEditsIndex()
    {
        $productsWithPendingEdits = Product::with(['user', 'categories', 'proposedCategories'])
            ->where('approved', true) // Only approved products can have pending *edits*
            ->where('has_pending_edits', true)
            ->orderByDesc('updated_at') // Show most recently edited first
            ->get();

        return view('admin.product_approvals.pending_edits_index', compact('productsWithPendingEdits'));
    }

    public function showEditDiff(Product $product)
    {
        // Ensure the product actually has pending edits and is approved
        if (! $product->approved || ! $product->has_pending_edits) {
            return redirect()->route('admin.products.pending-edits.index')->with('error', 'Product does not have pending edits or is not approved.');
        }

        $product->load(['user', 'categories', 'proposedCategories', 'lastEditor', 'techStacks', 'proposedTechStacks', 'media', 'customCategorySubmissions']);

        return view('admin.product_approvals.show_edit_diff', compact('product'));
    }

    public function approveEdits(Request $request, Product $product)
    {
        if (! $product->approved || ! $product->has_pending_edits) {
            return back()->with('error', 'Product does not have pending edits to approve or is not an approved product.');
        }

        // Update live data from proposed data
        if ($product->proposed_logo_path) {
            // Delete old live logo if it exists and is a stored file
            if ($product->logo && ! Str::startsWith($product->logo, 'http')) {
                Storage::disk('public')->delete($product->logo);
            }
            $product->logo = $product->proposed_logo_path;
        } elseif (isset($product->proposed_logo_path) && is_null($product->proposed_logo_path) && $product->logo && ! Str::startsWith($product->logo, 'http')) {
            // Handle explicit removal
            Storage::disk('public')->delete($product->logo);
            $product->logo = null;
        }

        // Handle Name/Link changes and Slug regeneration
        if ($product->proposed_name || $product->proposed_link) {
            $nameForSlug = $product->proposed_name ?? $product->name;
            $linkForSlug = $product->proposed_link ?? $product->link;

            $product->name = $product->proposed_name ?? $product->name;
            $product->link = $product->proposed_link ?? $product->link;

            $existsCheck = function ($slug) use ($product) {
                return Product::where('slug', $slug)->where('id', '!=', $product->id)->exists();
            };

            // If name changed, regenerate slug from name. If only link changed, maybe regenerate from link?
            // Let's stick to the logic used in InlineUpdateController: Name takes precedence.
            $textForSlug = $nameForSlug;
            if ($product->proposed_link && ! $product->proposed_name) {
                $textForSlug = $this->extractNameFromUrl($linkForSlug);
            }

            $product->slug = $this->slugService->generateUniqueSlug($textForSlug, $existsCheck);
        }

        $product->tagline = $product->proposed_tagline ?? $product->tagline;
        $product->product_page_tagline = $product->proposed_product_page_tagline ?? $product->product_page_tagline;
        $product->description = $product->proposed_description ?? $product->description;
        $product->video_url = $product->proposed_video_url ?? $product->video_url;
        $product->x_account = Product::normalizeXAccount($product->proposed_x_account ?? $product->x_account);
        $product->sell_product = ! is_null($product->proposed_sell_product) ? $product->proposed_sell_product : $product->sell_product;
        $product->asking_price = ! is_null($product->proposed_asking_price) ? $product->proposed_asking_price : $product->asking_price;
        $product->maker_links = $product->proposed_maker_links ?? $product->maker_links;
        $product->pricing_page_url = $product->proposed_pricing_page_url ?? $product->pricing_page_url;
        foreach (['hosting_provider', 'domain_registrar', 'hosting_details'] as $field) {
            if ($product->{'proposed_'.$field} !== null) {
                $product->{$field} = $product->{'proposed_'.$field} ?: null;
            }
        }

        // Sync categories and tech stacks
        $product->syncListingCategories(
            $product->proposedCategories()->pluck('categories.id')
                ->merge($product->nonSubmittableCategoryIds())->unique()->all()
        );
        $product->techStacks()->sync($product->proposedTechStacks()->pluck('tech_stacks.id')->toArray());
        $this->applyProposedScreenshot($product);

        $pendingCustomSubmissions = $product->customCategorySubmissions()->where('status', 'pending')->get();
        foreach ($pendingCustomSubmissions as $submission) {
            $decision = $request->input('custom_category_'.$submission->id);

            if ($decision === 'approve') {
                $slug = $request->input('custom_category_'.$submission->id.'_slug') ?: Str::slug($submission->name);
                $description = $request->input('custom_category_'.$submission->id.'_description') ?? $submission->name;
                $metaDescription = $request->input('custom_category_'.$submission->id.'_meta_description') ?? $submission->name;

                $this->persistCustomSubmission($product, $submission, $slug, $description, $metaDescription);
            } elseif ($decision === 'reject') {
                $submission->update(['status' => 'rejected']);
            }
        }

        // Clear all proposed data
        $product->proposed_logo_path = null;
        $product->proposed_additional_image = null;
        $product->proposed_screenshot_path = null;
        $product->proposed_screenshot_thumb_path = null;
        $product->proposed_screenshot_medium_path = null;
        $product->proposed_tagline = null;
        $product->proposed_description = null;
        $product->proposed_name = null;
        $product->proposed_link = null;
        $product->proposed_video_url = null;
        $product->proposed_x_account = null;
        $product->proposed_sell_product = null;
        $product->proposed_asking_price = null;
        $product->proposed_maker_links = null;
        $product->proposed_product_page_tagline = null;
        $product->proposed_pricing_page_url = null;
        $product->proposed_hosting_provider = null;
        $product->proposed_hosting_details = null;
        $product->proposed_domain_registrar = null;

        $product->proposedCategories()->detach();
        $product->proposedTechStacks()->detach();
        $product->has_pending_edits = false;

        $product->save();

        return redirect()->route('admin.products.pending-edits.index')->with('success', 'Product edits approved and applied.');
    }

    public function rejectEdits(Product $product)
    {
        if (! $product->approved || ! $product->has_pending_edits) {
            return back()->with('error', 'Product does not have pending edits to reject.');
        }

        // Delete the proposed logo file if it exists
        if ($product->proposed_logo_path) {
            Storage::disk('public')->delete($product->proposed_logo_path);
        }
        $this->deleteProposedScreenshotFiles($product);

        // Clear all proposed data
        $product->proposed_logo_path = null;
        $product->proposed_additional_image = null;
        $product->proposed_screenshot_path = null;
        $product->proposed_screenshot_thumb_path = null;
        $product->proposed_screenshot_medium_path = null;
        $product->proposed_tagline = null;
        $product->proposed_description = null;
        $product->proposed_name = null;
        $product->proposed_link = null;
        $product->proposed_video_url = null;
        $product->proposed_x_account = null;
        $product->proposed_sell_product = null;
        $product->proposed_asking_price = null;
        $product->proposed_maker_links = null;
        $product->proposed_product_page_tagline = null;
        $product->proposed_pricing_page_url = null;
        $product->proposed_hosting_provider = null;
        $product->proposed_hosting_details = null;
        $product->proposed_domain_registrar = null;

        $product->proposedCategories()->detach();
        $product->proposedTechStacks()->detach();
        $product->customCategorySubmissions()->where('status', 'pending')->update(['status' => 'rejected']);
        $product->has_pending_edits = false;

        $product->save();

        return redirect()->route('admin.products.pending-edits.index')->with('success', 'Proposed product edits rejected.');
    }

    public function approveCustomCategory(Request $request, Product $product, \App\Models\CustomCategorySubmission $submission)
    {
        abort_unless($submission->product_id === $product->id, 404);

        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'slug' => 'required|string|max:255',
            'description' => 'required|string',
            'meta_description' => 'required|string|max:255',
        ]);

        try {
            \DB::beginTransaction();

            $submission = $submission->newQuery()->lockForUpdate()->findOrFail($submission->id);
            if ($submission->status === 'rejected') {
                \DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'This custom category was discarded. Reload the page to continue.',
                ], 409);
            }

            $slug = $request->slug;
            if ($submission->status === 'pending' && $request->has('name') && $request->name !== $submission->name) {
                $submission->update(['name' => $request->name]);
                $slug = Str::slug($submission->name);
            }

            $this->persistCustomSubmission(
                $product,
                $submission,
                $slug,
                $request->description,
                $request->meta_description
            );

            \DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Custom category approved successfully.',
                'remaining_count' => $product->customCategorySubmissions()->where('status', 'pending')->count(),
            ]);
        } catch (\Exception $e) {
            \DB::rollBack();
            \Illuminate\Support\Facades\Log::error('Error approving custom category: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to approve custom category: '.$e->getMessage(),
            ], 500);
        }
    }

    public function generateCategorySeo(Request $request, \App\Services\CategoryDescriptionGenerator $generator)
    {
        $request->validate([
            'category_name' => 'required|string|max:255',
            'category_type' => 'nullable|string|max:50',
        ]);

        try {
            $result = $generator->generate($request->category_name, [
                'category_type' => $request->input('category_type'),
            ]);

            if ($result) {
                return response()->json([
                    'success' => true,
                    'data' => $result,
                    'trace' => $generator->trace(),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'AI could not generate distinct category SEO copy right now. Please try again.',
                'trace' => $generator->trace(),
            ], 422);

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('generateCategorySeo Error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while generating content.',
                'trace' => $generator->trace(),
            ], 500);
        }
    }

    protected $slugService;

    public function __construct(\App\Services\SlugService $slugService)
    {
        $this->slugService = $slugService;
    }

    private function persistCustomSubmission(Product $product, \App\Models\CustomCategorySubmission $submission, string $slug, ?string $description = null, ?string $metaDescription = null): void
    {
        if ($submission->status === 'approved') {
            return;
        }

        if (in_array($submission->type, ['category', 'use_case', 'best_for', 'platform'], true)) {
            $category = \App\Models\Category::firstOrCreate(
                ['name' => $submission->name],
                [
                    'slug' => $slug,
                    'description' => $description,
                    'meta_description' => $metaDescription,
                ]
            );

            $typeNames = match ($submission->type) {
                'use_case' => CategoryTypeRegistry::namesFor(CategoryTypeRegistry::USE_CASE),
                'best_for' => CategoryTypeRegistry::namesFor(CategoryTypeRegistry::BEST_FOR),
                'platform' => CategoryTypeRegistry::namesFor(CategoryTypeRegistry::PLATFORM),
                default => [CategoryTypeRegistry::SOFTWARE_NAME],
            };

            $typeIds = \App\Models\Type::whereIn('name', $typeNames)->pluck('id');
            if ($typeIds->isNotEmpty()) {
                $category->types()->syncWithoutDetaching($typeIds->all());
            }
            $product->syncListingCategories([$category->id], false);
        } elseif ($submission->type === 'tech_stack') {
            $techStack = \App\Models\TechStack::firstOrCreate(
                ['name' => $submission->name],
                ['slug' => $slug]
            );

            $product->techStacks()->syncWithoutDetaching([$techStack->id]);
        }

        $submission->update(['status' => 'approved']);
    }

    private function applyProposedScreenshot(Product $product): void
    {
        $this->applyPrimaryScreenshot($product);
        if ($asset = $product->proposed_additional_image) {
            $media = $product->media()->whereIn('type', ['image', 'screenshot'])->orderBy('id')->skip(1)->first();
            $attributes = array_merge($asset, ['type' => 'image', 'alt_text' => ProductMediaSeo::productMediaAltText($product, 'image', 2)]);
            if ($media) {
                $this->deleteMediaFiles($media->path, $media->path_thumb, $media->path_medium);
                $media->update($attributes);
            } else {
                $product->media()->create($attributes);
            }
        }

    }

    private function applyPrimaryScreenshot(Product $product): void
    {
        if (! $product->proposed_screenshot_path) {
            return;
        }

        $liveMedia = $product->media()
            ->whereIn('type', ['image', 'screenshot'])
            ->orderBy('id')
            ->first();

        if ($liveMedia) {
            $this->deleteMediaFiles($liveMedia->path, $liveMedia->path_thumb, $liveMedia->path_medium);
            $liveMedia->path = $product->proposed_screenshot_path;
            $liveMedia->path_thumb = $product->proposed_screenshot_thumb_path;
            $liveMedia->path_medium = $product->proposed_screenshot_medium_path;
            $liveMedia->alt_text = ProductMediaSeo::productMediaAltText($product, 'screenshot', 1);
            $liveMedia->type = 'screenshot';
            $liveMedia->save();

            return;
        }

        $product->media()->create([
            'path' => $product->proposed_screenshot_path,
            'path_thumb' => $product->proposed_screenshot_thumb_path,
            'path_medium' => $product->proposed_screenshot_medium_path,
            'alt_text' => ProductMediaSeo::productMediaAltText($product, 'screenshot', 1),
            'type' => 'screenshot',
        ]);
    }

    private function deleteProposedScreenshotFiles(Product $product): void
    {
        if ($asset = $product->proposed_additional_image) {
            $this->deleteMediaFiles($asset['path'], $asset['path_thumb'] ?? null, $asset['path_medium'] ?? null);
        }
        $this->deleteMediaFiles(
            $product->proposed_screenshot_path,
            $product->proposed_screenshot_thumb_path,
            $product->proposed_screenshot_medium_path
        );
    }

    private function deleteMediaFiles(?string ...$paths): void
    {
        foreach ($paths as $path) {
            if ($path && ! Str::startsWith($path, 'http')) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    private function extractNameFromUrl($url)
    {
        try {
            $host = parse_url($url, PHP_URL_HOST);
            if (! $host) {
                return $url;
            }

            $name = str_replace('www.', '', $host);
            $parts = explode('.', $name);

            return $parts[0];
        } catch (\Exception $e) {
            return $url;
        }
    }

    private function saveLaunch(Product $product): bool
    {
        $previous = $product->getOriginal('published_at');
        if ($product->getOriginal('approved') && $previous && $product->published_at
            && $previous->copy()->startOfWeek(1)->eq($product->published_at->copy()->startOfWeek(1))) {
            return $product->save();
        }

        return LaunchCapacity::book($product->published_at, 'published_at', fn () => $product->save(), $product->id);
    }

    private function saveApprovedProduct(Product $product): void
    {
        if ($product->generation_status === 'draft' || $product->generation_review_required) {
            $product->generation_status = 'ready';
            $product->generation_noindex = false;
            $product->generation_review_required = false;
        }

        $product->resolvePrimaryUseCase();
        $product->approved = true;

        if (! $this->saveLaunch($product) || ! $product->refresh()->approved) {
            throw new \RuntimeException("Approval was not saved for product {$product->id}.");
        }
    }

    private function clearPublishedProductCaches($products, array $extraWeekKeys = []): void
    {
        \Illuminate\Support\Facades\Cache::forget('promoted_products_homepage');
        \Illuminate\Support\Facades\Cache::forget('all_categories_homepage');
        \Illuminate\Support\Facades\Cache::forget('all_types_homepage');
        \Illuminate\Support\Facades\Cache::forget('active_weeks_homepage');
        \Illuminate\Support\Facades\Cache::forget('all_categories');

        $weekKeys = collect($products)
            ->filter(fn (Product $product) => $product->published_at)
            ->map(fn (Product $product) => $product->published_at->year.'_'.$product->published_at->weekOfYear)
            ->merge($extraWeekKeys)
            ->unique();

        foreach ($weekKeys as $weekKey) {
            $generalProductListCacheKey = 'product_list_week_'.$weekKey.'_'.now()->toDateString();
            \Illuminate\Support\Facades\Cache::forget($generalProductListCacheKey);
        }
    }
}
