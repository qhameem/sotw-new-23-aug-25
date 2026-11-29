<?php

use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\DeferredAssetController;
use App\Http\Controllers\Api\NavigationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\SeoApiController;
use App\Http\Controllers\Api\TechStackController;
use App\Http\Controllers\Api\UpvoteController;
use App\Http\Controllers\ProductController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    \Illuminate\Support\Facades\Log::info('Accessing /api/user route.');
    $user = $request->user();
    \Illuminate\Support\Facades\Log::info('User from /api/user:', ['user' => $user ? $user->toArray() : null]);

    return $user;
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::put('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('api.notifications.markAllAsRead');
    Route::put('/notifications/{notification_id}/read', [NotificationController::class, 'markAsRead'])->name('api.notifications.markAsRead');

    // Product Upvote Routes
    Route::post('/products/{product:slug}/upvote', [UpvoteController::class, 'store'])->name('api.products.upvote.store');
    Route::delete('/products/{product:slug}/upvote', [UpvoteController::class, 'destroy'])->name('api.products.upvote.destroy');
});

Route::get('/ga-stats', [AnalyticsController::class, 'getStats'])->name('api.ga-stats');
Route::get('/analytics/total-sessions', [AnalyticsController::class, 'getTotalSessions']);
Route::get('/deferred-assets', DeferredAssetController::class)->name('api.deferred-assets');
Route::get('/search', [SearchController::class, 'search'])->name('api.search');
Route::get('/search/defaults', [SearchController::class, 'defaults'])->name('api.search.defaults');
Route::get('/navigation/categories', [NavigationController::class, 'categories'])->name('api.navigation.categories');

// SEO API Routes
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::get('/ai-model-options', \App\Http\Controllers\Api\AiModelOptionsController::class)->name('api.aiModelOptions');
    Route::get('/seo/pages', [SeoApiController::class, 'getPages'])->name('api.seo.pages');
    Route::get('/seo/meta/{page_id}', [SeoApiController::class, 'getMeta'])->name('api.seo.meta');
    Route::post('/seo/meta', [SeoApiController::class, 'saveMeta'])->name('api.seo.saveMeta');
    Route::get('/seo/generation-prompts', [SeoApiController::class, 'getGenerationPrompts'])->name('api.seo.generationPrompts');
    Route::post('/seo/generation-prompts', [SeoApiController::class, 'saveGenerationPrompts'])->name('api.seo.saveGenerationPrompts');
});
Route::get('/get-cached-logos', [\App\Http\Controllers\Api\ProductMetaController::class, 'getCachedLogos']);
Route::get('/tech-stack/detect', [TechStackController::class, 'detect'])->middleware('throttle:20,1');
Route::get('/sidebar-search', [\App\Http\Controllers\Api\SearchController::class, 'sidebarSearch'])->name('sidebar.search');

Route::post('/impressions', [\App\Http\Controllers\ImpressionController::class, 'store']);

Route::post('/fetch-product-data', [ProductController::class, 'fetchProductData'])->middleware('throttle:20,1');
Route::post('/fetch-metadata', [\App\Http\Controllers\ProductController::class, 'fetchMetadata'])->middleware('throttle:20,1');
Route::post('/fetch-initial-metadata', [\App\Http\Controllers\ProductController::class, 'fetchInitialMetadata'])->middleware('throttle:10,1');
Route::post('/discover-logos', [ProductController::class, 'discoverLogos'])->middleware('throttle:10,1');
Route::post('/process-url', [\App\Http\Controllers\ProductController::class, 'processUrl'])->middleware('throttle:10,1');
Route::post('/process-url-stream', [\App\Http\Controllers\ProductController::class, 'processUrlStream'])->middleware('throttle:10,1');
Route::post('/check-product-url', [ProductController::class, 'checkUrl']);
Route::post('/generate-tagline', [\App\Http\Controllers\Api\TaglineController::class, 'generate'])->middleware(['auth:sanctum', 'throttle:20,1']);
Route::post('/generate-description', [\App\Http\Controllers\Api\DescriptionController::class, 'generate'])->middleware(['auth:sanctum', 'throttle:20,1']);
Route::get('/categories', [ProductController::class, 'getCategories']);
Route::get('/tech-stacks', [ProductController::class, 'getTechStacks']);
Route::post('/generate-ai-content', [ProductController::class, 'generateAiContent']);
Route::post('/detect-categories', [ProductController::class, 'detectCategories']);
Route::post('/verify-badge-placement', [ProductController::class, 'verifyBadgePlacement'])->middleware('throttle:10,1');

// Badge snippet API
Route::get('/badge-snippet-preview', function () {
    $badgeService = app(\App\Services\BadgeService::class);
    $embedData = $badgeService->getEmbedData();

    return response()->json([
        'snippet' => $embedData['snippet'],
        'site_url' => $embedData['destination_url'],
        'badge_image_url' => $embedData['badge_image_url'],
        'badge_image_svg_url' => $embedData['badge_image_svg_url'] ?? null,
        'badge_image_png_url' => $embedData['badge_image_png_url'] ?? null,
        'badge_image_webp_url' => $embedData['badge_image_webp_url'] ?? null,
    ]);
});

Route::get('/badge-snippet/{product}', function (\App\Models\Product $product) {
    $badgeService = app(\App\Services\BadgeService::class);
    $embedData = $badgeService->getEmbedData();

    return response()->json([
        'snippet' => $embedData['snippet'],
        'product_url' => $embedData['destination_url'],
        'badge_image_url' => $embedData['badge_image_url'],
        'badge_image_svg_url' => $embedData['badge_image_svg_url'] ?? null,
        'badge_image_png_url' => $embedData['badge_image_png_url'] ?? null,
        'badge_image_webp_url' => $embedData['badge_image_webp_url'] ?? null,
    ]);
});

Route::post('/website-providers', \App\Http\Controllers\Api\WebsiteProviderController::class)->middleware('throttle:10,1');
