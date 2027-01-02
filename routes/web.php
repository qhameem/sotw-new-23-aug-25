<?php

use App\Http\Controllers\AdInteractionController;
use App\Http\Controllers\Admin\AdController;
use App\Http\Controllers\Admin\NewsletterIssueController;
use App\Http\Controllers\Admin\AdvertisingController;
use App\Http\Controllers\Admin\AdZoneController;
use App\Http\Controllers\Admin\ArticleCategoryController;
use App\Http\Controllers\Admin\ArticlePostController;
use App\Http\Controllers\Admin\ArticleTagController;
use App\Http\Controllers\Admin\BadgeController as AdminBadgeController;
use App\Http\Controllers\Admin\CategoryController; // Added
use App\Http\Controllers\Admin\SearchHistoryController;
use App\Http\Controllers\Admin\SystemErrorController;
use App\Http\Controllers\Admin\ThemeController; // Added
use App\Http\Controllers\Admin\UserController; // Added
use App\Http\Controllers\Api\ProductMetaController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\ArticleEditorController;
use App\Http\Controllers\Auth\LoginModalContentController;
use App\Http\Controllers\BadgeController; // Added for public articles
use App\Http\Controllers\IndexNowKeyController;
use App\Http\Controllers\LaunchReadinessController; // Added for topics page
use App\Http\Controllers\LaunchReadinessWorkspaceController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\ProductClaimController;
use App\Http\Controllers\ProductCollectionController;
use App\Http\Controllers\ProductCollectionItemController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductInlineUpdateController;
use App\Http\Controllers\ProductInteractionController;
use App\Http\Controllers\ProductOgImageController;
use App\Http\Controllers\ProductReviewController;
use App\Http\Controllers\ProductSubmissionDraftController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RedirectController;
use App\Http\Controllers\SearchModalContentController;
use App\Http\Controllers\SiteManifestController;
use App\Http\Controllers\StripeController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TodoListController;
use App\Http\Controllers\ToolAuthController;
use App\Http\Controllers\ToolGoogleLoginController;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\VideoController;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\ToolSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::resource('product-reviews', ProductReviewController::class)->only(['create', 'store']);

Route::post('/set-intended-url', [RedirectController::class, 'setIntendedUrl'])->name('set-intended-url');
Route::post('/api/search/log', [\App\Http\Controllers\Api\SearchController::class, 'log'])
    ->middleware('throttle:60,1')
    ->name('api.search.log');
Route::get('/search-modal-content', SearchModalContentController::class)->name('search.modal-content');
Route::get('/auth/login-modal-content', LoginModalContentController::class)->name('auth.login-modal-content');
Route::post('/fetch-videos', [VideoController::class, 'fetch'])->middleware('throttle:20,1')->name('fetch-videos');
Route::get('/ads/{ad}/click', [AdInteractionController::class, 'click'])->name('ads.click');
Route::get('/ads/{ad}/impression', [AdInteractionController::class, 'impression'])->name('ads.impression');
Route::get('/product/{product:slug}/click', [ProductInteractionController::class, 'click'])->name('products.click');
Route::get('/product/{product:slug}/og-image.jpg', ProductOgImageController::class)->name('products.og-image');
Route::get('/site.webmanifest', SiteManifestController::class)->name('site.manifest');
Route::get('/llms.txt', fn (\Illuminate\Http\Request $request) => app(\App\Http\Controllers\MarkdownController::class)->discovery($request, 'llms.txt'))->name('agent.index');
Route::get('/llms-full.txt', fn (\Illuminate\Http\Request $request) => app(\App\Http\Controllers\MarkdownController::class)->discovery($request, 'llms-full.txt'))->name('agent.full');
Route::get('/ai.txt', fn (\Illuminate\Http\Request $request) => app(\App\Http\Controllers\MarkdownController::class)->discovery($request, 'ai.txt'))->name('agent.policy');
Route::get('/robots.txt', fn (\Illuminate\Http\Request $request) => app(\App\Http\Controllers\MarkdownController::class)->discovery($request, 'robots.txt'))->name('agent.robots');
Route::get('/api/md/_catalog', [\App\Http\Controllers\MarkdownController::class, 'catalog'])->name('agent.catalog');
Route::get('/api/md/{path?}', [\App\Http\Controllers\MarkdownController::class, 'show'])->where('path', '.*')->name('agent.markdown');
Route::get('/product/{slug}/document.{format}', [\App\Http\Controllers\AgentAccessController::class, 'product'])
    ->where('format', 'md|json')->name('products.document');
Route::get('/{key}.txt', IndexNowKeyController::class)
    ->where('key', '[A-Za-z0-9\-]{8,128}')
    ->name('indexnow.key');
Route::get('/indexnow/{key}.txt', IndexNowKeyController::class)->name('indexnow.key.legacy');

Route::get('/', [ProductController::class, 'home'])->name('home');
Route::get('/stats', \App\Http\Controllers\PlatformStatsController::class)->name('stats');
Route::post('/feedback', \App\Http\Controllers\FeedbackController::class)
    ->middleware('throttle:5,1')->name('feedback.store');
Route::get('/newsletter/archive', [NewsletterIssueController::class, 'archive'])->name('newsletter.archive');
Route::get('/newsletter/archive/{issue:week}', [NewsletterIssueController::class, 'published'])->name('newsletter.published');
Route::get('/newsletter', [NewsletterController::class, 'index'])->name('newsletter.index');
Route::post('/newsletter', [NewsletterController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('newsletter.store');

Route::get('/thank-you', function () {
    return view('subscription.thankyou');
})->name('subscription.thankyou');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified', 'profile.complete'])->name('dashboard');

Route::get('/add-product', [ProductController::class, 'createSubmission'])->name('products.create');

Route::middleware(['auth', 'profile.complete'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/notifications', [ProfileController::class, 'updateNotificationPreferences'])->name('profile.update.notifications'); // Added route
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/my/collections', [ProductCollectionController::class, 'index'])->name('collections.index');
    Route::post('/collections', [ProductCollectionController::class, 'store'])->name('collections.store');
    Route::patch('/collections/{collection}', [ProductCollectionController::class, 'update'])->name('collections.update');
    Route::delete('/collections/{collection}', [ProductCollectionController::class, 'destroy'])->name('collections.destroy');
    Route::post('/products/{product}/collections/sync', [ProductCollectionItemController::class, 'sync'])->name('products.collections.sync');
    Route::patch('/collections/{collection}/products/{product}', [ProductCollectionItemController::class, 'update'])->name('collections.items.update');
    Route::delete('/collections/{collection}/products/{product}', [ProductCollectionItemController::class, 'destroy'])->name('collections.items.destroy');
    Route::post('/products', [\App\Http\Controllers\ProductController::class, 'store'])->name('products.store');
    Route::post('/product-submission-drafts', [ProductSubmissionDraftController::class, 'store'])->name('product-submission-drafts.store');
    Route::post('/stripe/paid-submission/checkout', [StripeController::class, 'paidSubmissionCheckout'])->name('stripe.paid-submission.checkout');
    Route::post('/my-products/{product}/reverify-badge', \App\Http\Controllers\ReverifyProductBadgeController::class)
        ->middleware('throttle:6,1')->name('products.reverify-badge');
    Route::get('/my-products', [ProductController::class, 'myProducts'])->name('products.my');
    Route::patch('/products/{product}/inline-update', [ProductInlineUpdateController::class, 'update'])->name('products.inline-update');
    Route::post('/products/{product}/inline-update-logo', [ProductInlineUpdateController::class, 'updateLogo'])->name('products.inline-update-logo');
    Route::post('/products/{product}/add-media', [ProductInlineUpdateController::class, 'addMedia'])->name('products.add-media');
    Route::delete('/products/{product}/remove-media/{media}', [ProductInlineUpdateController::class, 'removeMedia'])->name('products.remove-media');
    Route::get('/submission-success/{product}', [ProductController::class, 'showSubmissionSuccess'])->name('products.submission.success');
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
    Route::get('/subscribe', [SubscriptionController::class, 'create'])->name('subscribe');
    Route::post('/stripe/checkout', [StripeController::class, 'checkout'])->name('stripe.checkout');

    // Article routes for authenticated users
    Route::get('/articles/create', [ArticleController::class, 'create'])->name('articles.create');
    Route::post('/articles', [ArticleController::class, 'store'])->name('articles.store');
    Route::get('/articles/{article:id}/edit', [ArticleController::class, 'edit'])->name('articles.edit');
    Route::put('/articles/{article:id}', [ArticleController::class, 'update'])->name('articles.update');
    Route::post('/articles/editor/autosave', [ArticleEditorController::class, 'autosave'])->name('articles.editor.autosave');
    Route::post('/articles/editor/upload-image', [ArticleEditorController::class, 'uploadImage'])->name('articles.editor.upload-image');
    Route::get('/articles/{article:id}/preview', [ArticleEditorController::class, 'preview'])->name('articles.preview');
    Route::post('/articles/revisions/{revision}/restore', [ArticleEditorController::class, 'restoreRevision'])->name('articles.revisions.restore');
    Route::get('/my-articles', [ArticleController::class, 'myArticles'])->name('articles.my');
    Route::get('/promote/success', [StripeController::class, 'promoteSuccess'])->name('promote.success');
    Route::post('/promote/update-date', [StripeController::class, 'updateDate'])->name('promote.update-date');
    Route::get('/stripe/paid-submission/success', [StripeController::class, 'paidSubmissionSuccess'])->name('stripe.paid-submission.success');
    Route::get('/stripe/paid-submission/confirmation/{checkout}', [StripeController::class, 'paidSubmissionConfirmation'])->name('stripe.paid-submission.confirmation');
    Route::patch('/stripe/paid-submission/confirmation/{checkout}/schedule-date', [StripeController::class, 'updatePaidSubmissionScheduleDate'])->name('stripe.paid-submission.schedule-date.update');
    Route::get('/stripe/paid-submission/cancel/{checkout}', [StripeController::class, 'paidSubmissionCancel'])->name('stripe.paid-submission.cancel');
});

Route::middleware(['auth', 'verified', 'profile.complete'])->group(function () {
    Route::get('/product/{product:slug}/claim', [ProductClaimController::class, 'create'])->name('products.claim.create');
    Route::post('/product/{product:slug}/claim', [ProductClaimController::class, 'store'])->name('products.claim.store');
    Route::delete('/product/{product:slug}/claim', [ProductClaimController::class, 'destroy'])->name('products.claim.destroy');
});

Route::get('/stripe/cancel', [StripeController::class, 'cancel'])->name('stripe.cancel');
Route::post('/stripe/webhook', [StripeController::class, 'webhook'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->name('stripe.webhook');
Route::post('/stripe/product-review-checkout', [StripeController::class, 'productReviewCheckout'])->name('stripe.product-review.checkout');
Route::get('/stripe/product-review/success', [StripeController::class, 'productReviewSuccess'])->name('stripe.product-review.success');

Route::post('signup-survey', \App\Http\Controllers\SignupSurveyController::class)
    ->middleware(['auth', 'profile.complete', 'throttle:20,1'])->name('signup-survey.store');

Route::middleware(['auth', 'profile.complete', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('signup-sources', [\App\Http\Controllers\Admin\SignupSourceController::class, 'index'])->name('signup-sources.index');
    Route::post('signup-sources', [\App\Http\Controllers\Admin\SignupSourceController::class, 'save'])->name('signup-sources.store');
    Route::patch('signup-sources/{source}', [\App\Http\Controllers\Admin\SignupSourceController::class, 'save'])->whereNumber('source')->name('signup-sources.update');
    Route::prefix('newsletters')->name('newsletters.')->controller(NewsletterIssueController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{issue}', 'edit')->name('edit');
        Route::put('/{issue}', 'update')->name('update');
        Route::get('/{issue}/preview', 'preview')->name('preview');
        Route::post('/{issue}/test', 'test')->middleware('throttle:5,10')->name('test');
        Route::post('/{issue}/approve', 'approve')->name('approve');
        Route::get('/{issue}/export', 'export')->name('export');
        Route::post('/{issue}/sync', 'sync')->middleware('throttle:10,1')->name('sync');
    });

    Route::get('feedback', [\App\Http\Controllers\Admin\FeedbackController::class, 'index'])->name('feedback.index');
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::patch('pages/{page}/text-style', [\App\Http\Controllers\Admin\CustomPageController::class, 'updateTextStyle'])->name('pages.text-style');
    Route::post('startup-directories', [\App\Http\Controllers\Admin\StartupDirectoryController::class, 'store'])->name('startup-directories.store');
    Route::patch('startup-directories/{directory}', [\App\Http\Controllers\Admin\StartupDirectoryController::class, 'update'])->name('startup-directories.update');
    Route::delete('startup-directories/{directory}', [\App\Http\Controllers\Admin\StartupDirectoryController::class, 'destroy'])->name('startup-directories.destroy');
    Route::patch('pages/{page}/directory-content', [\App\Http\Controllers\Admin\StartupDirectoryController::class, 'updateContent'])->name('pages.directory-content');
    Route::resource('pages', \App\Http\Controllers\Admin\CustomPageController::class)->except(['show', 'destroy']);
    Route::get('categories/export', [CategoryController::class, 'export'])->name('categories.export');
    Route::resource('categories', CategoryController::class);
    Route::get('errors', [SystemErrorController::class, 'index'])->name('errors.index');
    Route::patch('errors/{systemErrorReport}/resolve', [SystemErrorController::class, 'resolve'])->name('errors.resolve');
    Route::get('seo-opportunities', [\App\Http\Controllers\Admin\SeoOpportunityController::class, 'index'])->name('seo-opportunities.index');
    Route::post('seo-opportunities/import', [\App\Http\Controllers\Admin\SeoOpportunityController::class, 'import'])->middleware('throttle:5,1')->name('seo-opportunities.import');
    Route::get('search-history', [SearchHistoryController::class, 'index'])->name('search-history.index');
    // Define specific product routes BEFORE the resource controller for products
    // Test route for debugging 404
    Route::get('products/test-pending-edits', function () {
        return 'Test route for pending edits is working.';
    })->name('products.test-pending-edits');
    // Routes for managing edits to approved products
    Route::get('products/pending-edits', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'pendingEditsIndex'])->name('products.pending-edits.index');
    Route::get('products/{product}/review-edits', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'showEditDiff'])->name('products.review-edits');
    Route::post('products/{product}/approve-edits', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'approveEdits'])->name('products.approve-edits');
    Route::post('products/{product}/reject-edits', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'rejectEdits'])->name('products.reject-edits');
    Route::get('product-claims', [\App\Http\Controllers\Admin\ProductClaimController::class, 'index'])->name('product-claims.index');
    Route::post('product-claims/{productClaim}/approve', [\App\Http\Controllers\Admin\ProductClaimController::class, 'approve'])->name('product-claims.approve');
    Route::post('product-claims/{productClaim}/reject', [\App\Http\Controllers\Admin\ProductClaimController::class, 'reject'])->name('product-claims.reject');

    // Product Assignment endpoints used inline on the products page
    Route::get('products/autocomplete', [\App\Http\Controllers\Admin\ProductController::class, 'autocomplete'])->name('products.autocomplete');
    Route::post('products/assign', [\App\Http\Controllers\Admin\ProductAssignmentController::class, 'assign'])->name('products.assign.store');
    Route::get('users-search-ajax', [\App\Http\Controllers\Admin\ProductAssignmentController::class, 'searchUsers'])->name('users.search.ajax');

    Route::post('products/{product}/update-promotion', [\App\Http\Controllers\Admin\ProductController::class, 'updatePromotion'])->name('products.updatePromotion');
    Route::post('products/{product}/panel-logo', [\App\Http\Controllers\Admin\ProductController::class, 'updatePanelLogo'])->name('products.panel-logo');
    Route::post('products/{product}/unpublish', [\App\Http\Controllers\Admin\ProductController::class, 'unpublish'])->name('products.unpublish');
    Route::post('products/{product}/verify-badge', [\App\Http\Controllers\Admin\ProductController::class, 'verifyBadge'])->name('products.verify-badge');
    Route::resource('products', \App\Http\Controllers\Admin\ProductController::class); // Product resource routes last
    Route::resource('tech-stacks', \App\Http\Controllers\Admin\TechStackController::class);
    Route::resource('category-types', \App\Http\Controllers\Admin\CategoryTypeController::class);
    Route::get('advertising/detect-audience', [AdvertisingController::class, 'detectAudience'])->name('advertising.detect-audience');
    Route::get('advertising', [AdvertisingController::class, 'index'])->name('advertising.index');
    Route::get('advertising/create', fn () => redirect()->route('admin.ads.create', ['template' => 'sponsor']))->name('advertising.create');
    Route::patch('ads/{ad}/toggle-active', [AdController::class, 'toggleActive'])->name('ads.toggle-active');
    Route::post('ads/{ad}/duplicate', [AdController::class, 'duplicate'])->name('ads.duplicate');
    Route::resource('ads', AdController::class);
    Route::resource('ad-zones', AdZoneController::class);
    Route::resource('code-snippets', \App\Http\Controllers\Admin\CodeSnippetController::class);
    Route::get('product-approvals', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'index'])->name('product-approvals.index');
    Route::delete('product-approvals/{product}', [\App\Http\Controllers\Admin\ProductController::class, 'destroy'])->name('product-approvals.destroy');
    Route::get('product-submission-drafts', [\App\Http\Controllers\Admin\ProductSubmissionDraftController::class, 'index'])->name('product-submission-drafts.index');
    Route::get('product-approvals/{product}/preview', [ProductController::class, 'showProductPage'])->name('product-approvals.preview');
    Route::patch('products/{product}/use-case', [\App\Http\Controllers\Admin\ProductController::class, 'updateUseCase'])->name('products.use-case.update');
    Route::post('product-approvals/{product}/approve', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'approve'])->name('product-approvals.approve');
    Route::post('product-approvals/{product}/approve-custom-category/{submission}', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'approveCustomCategory'])->name('product-approvals.approve-custom-category');
    Route::post('product-approvals/generate-category-seo', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'generateCategorySeo'])->name('product-approvals.generate-category-seo');
    Route::post('product-approvals/{product}/disapprove', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'disapprove'])->name('product-approvals.disapprove');
    Route::post('product-approvals/bulk-approve', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'bulkApprove'])->name('product-approvals.bulk-approve');
    Route::post('product-approvals/publish-scheduled-now', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'publishScheduledNow'])->name('product-approvals.publish-scheduled-now');
    Route::post('product-approvals/bulk-manage', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'bulkManage'])->name('product-approvals.bulk-manage');
    Route::patch('product-approvals/{product}/publish-date', [\App\Http\Controllers\Admin\ProductApprovalController::class, 'updatePublishDate'])->name('product-approvals.publish-date.update');
    // Route::post('products/bulk-delete', [\App\Http\Controllers\Admin\ProductController::class, 'bulkDelete'])->name('products.bulk-delete'); // Commented out original
    // Custom category submissions routes
    Route::get('custom-category-submissions', [\App\Http\Controllers\Admin\CustomCategorySubmissionController::class, 'index'])->name('custom-category-submissions.index');
    Route::post('custom-category-submissions/{submission}/approve', [\App\Http\Controllers\Admin\CustomCategorySubmissionController::class, 'approve'])->name('custom-category-submissions.approve');
    Route::post('custom-category-submissions/{submission}/reject', [\App\Http\Controllers\Admin\CustomCategorySubmissionController::class, 'reject'])->name('custom-category-submissions.reject');

    // Theme settings
    // Temporarily remove 'role:admin' for testing if it affects /api/user redirect
    // Route::get('theme', [ThemeController::class, 'edit'])->name('theme.edit')->middleware(['auth']); // If you want to test it directly
    Route::get('theme', [ThemeController::class, 'edit'])->name('theme.edit'); // Test without role middleware
    Route::put('theme', [ThemeController::class, 'update'])->name('theme.update');

    // Articles Management Routes
    Route::prefix('articles')->name('articles.')->group(function () {
        // Admin ArticlePost routes using ID for binding
        Route::get('posts', [ArticlePostController::class, 'index'])->name('posts.index');
        Route::get('posts/create', [ArticlePostController::class, 'create'])->name('posts.create');
        Route::post('posts', [ArticlePostController::class, 'store'])->name('posts.store');
        Route::get('posts/{post:id}/edit', [ArticlePostController::class, 'edit'])->name('posts.edit'); // Explicitly bind by ID
        Route::put('posts/{post:id}', [ArticlePostController::class, 'update'])->name('posts.update');   // Explicitly bind by ID
        Route::delete('posts/{post:id}', [ArticlePostController::class, 'destroy'])->name('posts.destroy'); // Explicitly bind by ID
        Route::put('posts/{post:id}/toggle-staff-pick', [ArticlePostController::class, 'toggleStaffPick'])->name('posts.toggleStaffPick');
        // Admin show route, if needed, would also use ID
        // Route::get('posts/{post:id}', [ArticlePostController::class, 'show'])->name('posts.show');

        Route::resource('categories', ArticleCategoryController::class)->except(['show']);
        Route::resource('tags', ArticleTagController::class)->except(['show']);
        Route::post('posts/upload-featured-image', [ArticlePostController::class, 'uploadFeaturedImage'])->name('posts.uploadFeaturedImage');
    }); // End of articles prefix group

    // Admin Settings Routes (should be direct children of admin group)
    Route::patch('settings/home-hero', [\App\Http\Controllers\Admin\HomeHeroController::class, 'update'])->name('home-hero.update');
    Route::patch('settings/home-hero/description', [\App\Http\Controllers\Admin\HomeHeroController::class, 'updateDescription'])->name('home-hero.description.update');
    Route::patch('settings/home-hero/features/{feature}', [\App\Http\Controllers\Admin\HomeHeroController::class, 'updateFeature'])->where('feature', '[0-2]')->name('home-hero.features.update');
    Route::post('settings/home-hero/features/{feature}/icon', [\App\Http\Controllers\Admin\HomeHeroController::class, 'updateFeatureIcon'])->where('feature', '[0-2]')->name('home-hero.features.icon.update');
    Route::get('settings', [\App\Http\Controllers\Admin\SettingsController::class, 'index'])->name('settings.index');
    Route::post('settings/submission-success-modal', [\App\Http\Controllers\Admin\SettingsController::class, 'storeSubmissionSuccessModal'])
        ->name('settings.submission-success-modal.update');
    Route::get('settings/submission-success-preview/{type}', [ProductController::class, 'previewSubmissionSuccess'])
        ->whereIn('type', ['free', 'badge'])
        ->name('settings.submission-success-preview');
    Route::get('settings/product-description-templates', [\App\Http\Controllers\Admin\ProductDescriptionTemplateController::class, 'index'])->name('settings.product-description-templates.index');
    Route::post('settings/product-description-templates', [\App\Http\Controllers\Admin\ProductDescriptionTemplateController::class, 'store'])->name('settings.product-description-templates.store');
    Route::post('settings/export-database', [\App\Http\Controllers\Admin\SettingsController::class, 'exportDatabase'])->name('settings.exportDatabase');
    Route::post('settings/store-analytics', [\App\Http\Controllers\Admin\SettingsController::class, 'storeAnalyticsCode'])->name('settings.storeAnalyticsCode');
    Route::post('settings/send-test-email', [\App\Http\Controllers\Admin\SettingsController::class, 'sendTestEmail'])->name('settings.sendTestEmail');
    Route::post('settings/store-premium-product-spots', [\App\Http\Controllers\Admin\SettingsController::class, 'storePremiumProductSpots'])->name('settings.storePremiumProductSpots');
    Route::post('settings/store-publish-time', [\App\Http\Controllers\Admin\SettingsController::class, 'storePublishTime'])->name('settings.storePublishTime');
    Route::post('settings/store-admin-sandbox-mode', [\App\Http\Controllers\Admin\SettingsController::class, 'storeAdminSandboxMode'])->name('settings.storeAdminSandboxMode');
    Route::post('settings/store-free-launch-queue', [\App\Http\Controllers\Admin\SettingsController::class, 'storeFreeLaunchQueue'])->name('settings.storeFreeLaunchQueue');
    Route::post('settings/social-links', [\App\Http\Controllers\Admin\SettingsController::class, 'storeSocialLinks'])->name('settings.storeSocialLinks');
    Route::post('settings/store-tool-settings', [\App\Http\Controllers\Admin\SettingsController::class, 'storeToolSettings'])->name('settings.storeToolSettings');
    Route::post('settings/store-footer-embed-codes', [\App\Http\Controllers\Admin\SettingsController::class, 'storeFooterEmbedCodes'])->name('settings.storeFooterEmbedCodes');
    Route::post('settings/store-badge-embed-code', [\App\Http\Controllers\Admin\SettingsController::class, 'storeBadgeEmbedCode'])->name('settings.storeBadgeEmbedCode');
    Route::get('settings/email-templates', [\App\Http\Controllers\Admin\SettingsController::class, 'emailTemplates'])->name('settings.emailTemplates');
    Route::get('settings/screenshot-providers', [\App\Http\Controllers\Admin\SettingsController::class, 'screenshotProviders'])->name('settings.screenshotProviders');
    Route::get('settings/ai-provider-status', [\App\Http\Controllers\Admin\SettingsController::class, 'aiProviderStatus'])->name('settings.aiProviderStatus');
    Route::post('settings/ai-provider-enabled', [\App\Http\Controllers\Admin\SettingsController::class, 'storeAiProviderEnabled'])->name('settings.storeAiProviderEnabled');
    Route::post('settings/email-templates', [\App\Http\Controllers\Admin\SettingsController::class, 'storeEmailTemplates'])->name('settings.storeEmailTemplates');
    Route::post('settings/store-badge-image', [\App\Http\Controllers\Admin\SettingsController::class, 'storeBadgeImage'])->name('settings.storeBadgeImage');
    Route::get('settings/outbound-links/rules', [\App\Http\Controllers\Admin\OutboundLinkRuleController::class, 'index'])->name('outbound-links.rules.index');
    Route::post('settings/outbound-links/rules', [\App\Http\Controllers\Admin\OutboundLinkRuleController::class, 'store'])->name('outbound-links.rules.store');
    Route::put('settings/outbound-links/rules/{rule}', [\App\Http\Controllers\Admin\OutboundLinkRuleController::class, 'update'])->name('outbound-links.rules.update');
    Route::delete('settings/outbound-links/rules/{rule}', [\App\Http\Controllers\Admin\OutboundLinkRuleController::class, 'destroy'])->name('outbound-links.rules.destroy');
    Route::get('settings/outbound-links/discovered', [\App\Http\Controllers\Admin\OutboundLinkOccurrenceController::class, 'index'])->name('outbound-links.occurrences.index');
    Route::post('settings/outbound-links/discovered/rescan', [\App\Http\Controllers\Admin\OutboundLinkOccurrenceController::class, 'rescan'])->name('outbound-links.occurrences.rescan');
    Route::post('settings/outbound-links/discovered/quick-allow', [\App\Http\Controllers\Admin\OutboundLinkOccurrenceController::class, 'quickAllow'])->name('outbound-links.occurrences.quick-allow');

    // SEO Meta Tag Management
    Route::get('seo', function () {
        return view('admin.seo.index');
    })->name('seo.index');
    Route::resource('users', UserController::class)->only(['index', 'show']);
    Route::get('premium-products', [\App\Http\Controllers\Admin\PremiumProductController::class, 'index'])->name('premium-products.index');
    Route::get('product-reviews', [ProductReviewController::class, 'index'])->name('product-reviews.index');
    Route::patch('product-reviews/{product_review}', [ProductReviewController::class, 'update'])->name('product-reviews.update');
    Route::delete('premium-products/{premium_product}', [\App\Http\Controllers\Admin\PremiumProductController::class, 'destroy'])->name('premium-products.destroy');
    Route::resource('badges', AdminBadgeController::class)->except(['show', 'edit', 'update']);
    Route::get('product-discovery', [\App\Http\Controllers\Admin\ProductDiscoveryController::class, 'index'])->name('product-discovery.index');
    Route::post('product-discovery/inspect', [\App\Http\Controllers\Admin\ProductDiscoveryController::class, 'inspect'])->name('product-discovery.inspect');
    Route::post('product-discovery/sources', [\App\Http\Controllers\Admin\ProductDiscoveryController::class, 'store'])->name('product-discovery.sources.store');
    Route::put('product-discovery/sources/{source}', [\App\Http\Controllers\Admin\ProductDiscoveryController::class, 'update'])->name('product-discovery.sources.update');
    Route::delete('product-discovery/sources/{source}', [\App\Http\Controllers\Admin\ProductDiscoveryController::class, 'destroy'])->name('product-discovery.sources.destroy');
    Route::patch('product-discovery/sources/{source}/toggle', [\App\Http\Controllers\Admin\ProductDiscoveryController::class, 'toggle'])->name('product-discovery.sources.toggle');
    Route::post('product-discovery/sources/{source}/scan', [\App\Http\Controllers\Admin\ProductDiscoveryController::class, 'scan'])->name('product-discovery.sources.scan');
    Route::patch('product-discovery/recommendations/{recommendation}', [\App\Http\Controllers\Admin\ProductDiscoveryController::class, 'updateRecommendation'])->name('product-discovery.recommendations.update');
}); // End of admin prefix group

Route::get('/get-the-badge', [BadgeController::class, 'index'])->name('badges.index');

Route::get('/api/product-meta', ProductMetaController::class);
Route::get('/check-product-url', [ProductController::class, 'checkUrl']);
Route::get('/fetch-url-data', [ProductController::class, 'fetchUrlData'])->middleware('throttle:20,1')->name('fetch-url-data');

// Topics page to display all categories
Route::get('/topics', [TopicController::class, 'index'])->name('topics.index');
// Individual Topic/Category page
Route::get('/topics/{category:slug}', [TopicController::class, 'show'])->name('topics.category');
// Categories page (alias for topics)
Route::get('/categories', [TopicController::class, 'index'])->name('categories.index');
Route::get('/software/{group}/page/{page}', [\App\Http\Controllers\BroadCategoryController::class, 'show'])
    ->whereIn('group', \App\Services\CategoryNavigationService::broadGroupKeys())
    ->whereNumber('page')
    ->name('software-groups.page');
Route::get('/software/{group}', [\App\Http\Controllers\BroadCategoryController::class, 'show'])
    ->whereIn('group', \App\Services\CategoryNavigationService::broadGroupKeys())
    ->name('software-groups.show');
Route::get('/use-case/{category:slug}/page/{page}', [ProductController::class, 'categoryProducts'])
    ->whereNumber('page')
    ->name('use-cases.show.page');
Route::get('/use-case/{category:slug}', [ProductController::class, 'categoryProducts'])->name('use-cases.show');
Route::get('/best-for/{category:slug}/page/{page}', [ProductController::class, 'categoryProducts'])
    ->whereNumber('page')
    ->name('best-for.show.page');
Route::get('/best-for/{category:slug}', [ProductController::class, 'categoryProducts'])->name('best-for.show');
Route::get('/platform/{category:slug}/page/{page}', [ProductController::class, 'categoryProducts'])
    ->whereNumber('page')
    ->name('platforms.show.page');
Route::get('/platform/{category:slug}', [ProductController::class, 'categoryProducts'])->name('platforms.show');
Route::get('/category/{category:slug}/page/{page}', [ProductController::class, 'legacyCategoryProducts'])
    ->whereNumber('page')
    ->name('categories.show.page');
Route::get('/category/{category:slug}', [ProductController::class, 'legacyCategoryProducts'])->name('categories.show');
Route::get('/products', \App\Http\Controllers\ProductCatalogController::class)->name('products.catalog');
Route::get('/products/dates', [ProductController::class, 'getProductDates']);
Route::get('/date/{date}', [ProductController::class, 'productsByDate'])->where('date', '\d{4}-\d{2}-\d{2}')->name('products.byDate');

Route::get('/week', [ProductController::class, 'redirectToCurrentWeek'])->name('products.weekly.redirect');
Route::get('/week/{year}/{week}', [ProductController::class, 'productsByWeek'])->name('products.byWeek');

Route::get('/monthly', [ProductController::class, 'redirectToCurrentMonth'])->name('products.monthly.redirect');
Route::get('/monthly/{year}/{month}', [ProductController::class, 'productsByMonth'])->name('products.byMonth');

Route::get('/yearly', [ProductController::class, 'redirectToCurrentYear'])->name('products.yearly.redirect');
Route::get('/yearly/{year}', [ProductController::class, 'productsByYear'])->name('products.byYear');
Route::get('/products/search', [ProductController::class, 'search'])->name('products.search');
Route::get('/collections/{owner:public_handle}/{collectionSlug}', [ProductCollectionController::class, 'show'])->name('collections.show');

Route::get('/test-notification', function () {
    if (Auth::check()) {
        /** @var User $user */
        $user = Auth::user();
        // Send a sample UserMentioned notification
        $user->notify(new \App\Notifications\UserMentioned('This is a test notification from the test route!', '/profile'));

        return 'Test notification sent to '.$user->email.'. Check your notification bell!';
    }

    return 'You need to be logged in to test notifications.';
})->middleware('auth')->name('test.notification');

// Public blog and legacy article links
Route::get('/articles/{path?}', function (?string $path = null) {
    return redirect()->to(url()->query('/blog'.($path !== null ? '/'.$path : ''), request()->query()), 301);
})->where('path', '[^/]+|(?:category|tag)/[^/]+')->name('articles.legacy');

Route::prefix('blog')->name('articles.')->group(function () {
    Route::get('/', [ArticleController::class, 'index'])->name('index');
    Route::get('/search', [ArticleController::class, 'search'])->name('search');
    Route::get('/feed', [ArticleController::class, 'feed'])->name('feed'); // Will be handled by Spatie Feed package
    Route::get('/category/{articleCategory:slug}', [ArticleController::class, 'category'])->name('category');
    Route::get('/tag/{articleTag:slug}', [ArticleController::class, 'tag'])->name('tag');
    Route::get('/{article:slug}', [ArticleController::class, 'show'])->name('show'); // Must be last to avoid conflict
});

use App\Http\Controllers\Auth\GoogleLoginController; // We will create this controller next

// Google OAuth routes
Route::get('/auth/google', [GoogleLoginController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleLoginController::class, 'handleGoogleCallback'])->name('auth.google.callback');
require __DIR__.'/auth.php';

// About Page
Route::get('/about', function () {
    return view('site.about');
})->name('about');
// Legal Page
Route::view('/refund-policy', 'site.refund-policy')->name('refund-policy');
Route::view('/pricing', 'site.pricing')->name('pricing');


Route::get('/legal', function () {
    return view('site.legal');
})->name('legal');
// FAQ Page
Route::get('/faq', function () {
    return view('site.faq');
})->name('faq');

use App\Http\Controllers\PseoController;

// pSEO pages
Route::get('/alternatives', \App\Http\Controllers\AlternativesDirectoryController::class)->name('alternatives.index');

foreach (config('legacy_redirects', []) as $source => $destination) {
    Route::redirect($source, $destination, 301);
}

Route::get('/best/{category:slug}/for/{bestfor:slug}', [PseoController::class, 'bestFor'])->name('pseo.bestFor');
Route::get('/best/{category:slug}', [PseoController::class, 'bestOf'])->name('pseo.best');
Route::get('/alternatives/{product:slug}', [PseoController::class, 'alternatives'])->name('pseo.alternatives');
Route::get('/built-with/{techstack:slug}', [PseoController::class, 'builtWith'])->name('pseo.builtWith');
Route::get('/compare/{params}', [PseoController::class, 'compare'])->name('pseo.compare')->where('params', '.+-vs-.+');
Route::get('/software/{pricing:slug}', [PseoController::class, 'pricingModel'])->name('pseo.pricing');
Route::post('/products/{product}/upvote', [ProductController::class, 'upvote'])->name('products.upvote');
Route::get('/product/{product:slug}', [ProductController::class, 'showProductPage'])->name('products.show');

use App\Http\Controllers\PremiumSpotController;

Route::redirect('/fast-track', '/add-product', 301)->name('fast-track.index');

Route::redirect('/fast-track-approval', '/add-product', 301)->name('fast-track-approval');

Route::get('/premium-spot', [PremiumSpotController::class, 'index'])->name('premium-spot.index');
Route::post('/premium-spot/checkout', [PremiumSpotController::class, 'checkout'])->name('premium-spot.checkout');
Route::get('/premium-spot/success', [PremiumSpotController::class, 'success'])->name('premium-spot.success');

Route::get('/software-review', function () {
    return view('site.software-review');
})->name('software-review');

Route::get('/changelog', [App\Http\Controllers\ChangelogController::class, 'index'])->name('changelog.index');
Route::post('/changelog', [App\Http\Controllers\ChangelogController::class, 'store'])
    ->middleware(['auth', 'profile.complete', 'role:admin'])
    ->name('changelog.store');
Route::patch('/changelog/{changelog}', [App\Http\Controllers\ChangelogController::class, 'update'])
    ->middleware(['auth', 'profile.complete', 'role:admin'])
    ->name('changelog.update');
Route::delete('/changelog/{changelog}', [App\Http\Controllers\ChangelogController::class, 'destroy'])
    ->middleware(['auth', 'profile.complete', 'role:admin'])
    ->name('changelog.destroy');

Route::get('/premium-spot-details', [\App\Http\Controllers\PremiumSpotController::class, 'details'])->name('premium-spot.details');

Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('email-logs', [\App\Http\Controllers\Admin\EmailLogController::class, 'index'])->name('email-logs.index');
});

Route::get('/free-todo-list-tool/{path?}', function (ToolSettings $toolSettings, ?string $path = null) {
    $target = $toolSettings->path(ToolSettings::TODO_LIST_KEY);

    if ($path) {
        $target .= '/'.ltrim($path, '/');
    }

    $queryString = request()->getQueryString();

    return redirect($queryString ? $target.'?'.$queryString : $target, 301);
})->where('path', '.*');

Route::prefix('tools/{toolSlug}')
    ->middleware('configured.tool:todo_list')
    ->where(['toolSlug' => '[A-Za-z0-9\-]+'])
    ->name('todolists.')
    ->group(function () {
        Route::get('/', [TodoListController::class, 'index'])->name('index');
        Route::post('/', [TodoListController::class, 'store'])->name('store');
        Route::put('/{todoList}', [TodoListController::class, 'update'])->name('update');
        Route::patch('/{todoList}', [TodoListController::class, 'updateName'])->name('update.name');
        Route::delete('/{todoList}', [TodoListController::class, 'destroy'])->name('destroy');
        Route::get('/{todoList}/export', [TodoListController::class, 'export'])->name('export');

        Route::post('/{todoList}/items', [TodoListController::class, 'storeItem'])->name('items.store');
        Route::put('/items/{todoListItem}', [TodoListController::class, 'updateItem'])->name('items.update');
        Route::delete('/items/{todoListItem}', [TodoListController::class, 'destroyItem'])->name('items.destroy');
    });

Route::prefix('tools/{toolSlug}')
    ->middleware('configured.tool:launch_readiness')
    ->where(['toolSlug' => '[A-Za-z0-9\-]+'])
    ->name('launch-readiness.')
    ->group(function () {
        Route::get('/', \App\Http\Controllers\PublicToolController::class)
            ->withoutMiddleware('configured.tool:launch_readiness')->name('index');
        Route::post('/analyze', [LaunchReadinessController::class, 'analyze'])->middleware('throttle:30,1')->name('analyze');
        Route::get('/public-scans', [LaunchReadinessController::class, 'history'])->name('history');
        Route::get('/history', [LaunchReadinessController::class, 'redirectHistory'])->name('history.redirect');
        Route::get('/terms-and-conditions', [LaunchReadinessController::class, 'policy'])
            ->defaults('policy', 'terms')->name('policies.terms');
        Route::get('/privacy-policy', [LaunchReadinessController::class, 'policy'])
            ->defaults('policy', 'privacy')->name('policies.privacy');
        Route::get('/results/{toolScan:result_token}', [LaunchReadinessController::class, 'show'])->name('results.show');
        Route::get('/results/{toolScan:result_token}/markdown', [LaunchReadinessController::class, 'downloadMarkdown'])->name('results.markdown');

        Route::middleware('guest:tool_user')->group(function () {
            Route::get('/login', [ToolAuthController::class, 'create'])->name('auth.login');
            Route::post('/login', [ToolAuthController::class, 'send'])->name('auth.email.send');
            Route::post('/auth/email-otp', [ToolAuthController::class, 'verify'])->name('auth.email.verify');
            Route::get('/auth/google', [ToolGoogleLoginController::class, 'redirectToGoogle'])->name('auth.google');
            Route::get('/auth/google/callback', [ToolGoogleLoginController::class, 'handleGoogleCallback'])->name('auth.google.callback');
        });

        Route::middleware('auth:tool_user')->group(function () {
            Route::get('/dashboard', [LaunchReadinessWorkspaceController::class, 'dashboard'])->name('dashboard');
            Route::patch('/dashboard/branding', [LaunchReadinessWorkspaceController::class, 'updateBranding'])->name('dashboard.branding.update');
            Route::post('/dashboard/scans/clear', [LaunchReadinessWorkspaceController::class, 'clearScans'])->name('dashboard.scans.clear');
            Route::post('/dashboard/scans/bulk', [LaunchReadinessWorkspaceController::class, 'bulkScans'])->name('dashboard.scans.bulk');
            Route::post('/dashboard/scans/{toolScan:result_token}/recheck', [LaunchReadinessWorkspaceController::class, 'recheck'])->name('dashboard.scans.recheck');
            Route::get('/settings', [LaunchReadinessWorkspaceController::class, 'settings'])->name('settings');
            Route::patch('/settings/badges', [LaunchReadinessWorkspaceController::class, 'updateBadges'])->name('settings.badges.update');
            Route::patch('/settings/profile', [LaunchReadinessWorkspaceController::class, 'updateProfile'])->name('settings.profile.update');
            Route::delete('/settings/account', [LaunchReadinessWorkspaceController::class, 'destroyAccount'])->name('settings.account.destroy');
            Route::post('/logout', [ToolAuthController::class, 'destroy'])->name('auth.logout');
        });

        Route::get('/{guideSlug}', [LaunchReadinessController::class, 'guide'])
            ->where(['guideSlug' => '[A-Za-z0-9\-]+'])
            ->name('guides.show');
    });

// Resolve custom pages after application routes and legacy product redirects.
Route::get('/{product_name}', \App\Http\Controllers\RootPageController::class)
    ->name('custom-pages.show')
    ->where('product_name', '^(?!admin|api|auth|images|storage|css|js|articles|topics|category|date|weekly|monthly|yearly|my-products|add-product|subscribe|promote|fast-track|premium-spot|product-reviews|about|legal|faq|dashboard|profile|login|register|signup|password|email|logout|refund-policy|home|set-intended-url|thank-you|stripe|temporary-bulk-delete-test-no-name|check-product-url|test-notification|software-review|premium-spot-details|changelog|free-todo-list-tool|tools|best|alternatives|built-with|compare|software)[^/]+$');
