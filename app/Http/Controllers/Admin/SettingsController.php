<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductDescriptionTemplate;
use App\Support\ProductDescriptionTemplates;
use App\Services\AiProviderStatusService;
use App\Services\BadgeService;
use App\Services\ScreenshotService;
use App\Support\FreeLaunchQueueSettings;
use App\Support\PremiumLaunchPricing;
use App\Support\SubmissionSuccessModalSettings;
use App\Support\ToolSettings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class SettingsController extends Controller
{
    /**
     * Display the admin settings page.
     */
    public function index(AiProviderStatusService $aiProviderStatusService, ScreenshotService $screenshotService, ProductDescriptionTemplates $descriptionTemplates)
    {
        $settings = $this->loadSettings();
        $toolSettings = app(ToolSettings::class);
        $googleAnalyticsCode = $settings['google_analytics_code'] ?? '';
        $hasHeaderCodeInjection = filled(trim((string) $googleAnalyticsCode));
        $premiumProductSpots = $settings['premium_product_spots'] ?? 6;
        $premiumLaunchPrice = number_format(PremiumLaunchPricing::cents() / 100, 2, '.', '');
        $freeLaunchQueueMonths = FreeLaunchQueueSettings::months();
        $productPublishTime = $settings['product_publish_time'] ?? '07:00';
        $adminSandboxEnabled = (bool) ($settings['admin_add_product_sandbox_enabled'] ?? true);
        $todoListToolSlug = $toolSettings->slug(ToolSettings::TODO_LIST_KEY);
        $todoListToolPath = $toolSettings->path(ToolSettings::TODO_LIST_KEY);
        $badgeService = app(BadgeService::class);
        $embedData = $badgeService->getEmbedData();
        $badgeImageUrl = $embedData['badge_image_url'];
        $badgeImageSvgUrl = $embedData['badge_image_svg_url'] ?? null;
        $badgeImagePngUrl = $embedData['badge_image_png_url'] ?? null;
        $badgeImageWebpUrl = $embedData['badge_image_webp_url'] ?? null;
        $badgeEmbedCode = $embedData['snippet'];
        $footerBadgeEmbedCodes = $this->normalizeFooterBadgeEmbedCodes($settings['footer_badge_embed_codes'] ?? []);
        $footerBadgeEmbedDofollow = $this->normalizeFooterBadgeEmbedDofollow(
            $settings['footer_badge_embed_dofollow'] ?? [],
            count($footerBadgeEmbedCodes)
        );
        $aiProviderStatusSnapshots = $aiProviderStatusService->latestSnapshots();

        $descriptionTemplates->ensureDefaultExists();
        $templates = ProductDescriptionTemplate::query()->latest('updated_at')->get();
        $screenshotDashboard = $screenshotService->providerDashboard();
        $configuredProviders = $screenshotDashboard['configured_providers'];
        $providerSnapshots = $screenshotDashboard['snapshots'];
        $availableProviderOrder = $screenshotDashboard['available_provider_order'];
        $appearanceSettings = app(ThemeController::class)->settingsData();

        return view('admin.settings.index', array_merge($appearanceSettings, [
            'submissionSuccessModal' => SubmissionSuccessModalSettings::get(),
        ], compact(
            'googleAnalyticsCode',
            'hasHeaderCodeInjection',
            'premiumProductSpots',
            'premiumLaunchPrice',
            'freeLaunchQueueMonths',
            'productPublishTime',
            'adminSandboxEnabled',
            'todoListToolSlug',
            'todoListToolPath',
            'badgeImageUrl',
            'badgeImageSvgUrl',
            'badgeImagePngUrl',
            'badgeImageWebpUrl',
            'badgeEmbedCode',
            'footerBadgeEmbedCodes',
            'footerBadgeEmbedDofollow',
            'aiProviderStatusSnapshots',
            'templates',
            'configuredProviders',
            'providerSnapshots',
            'availableProviderOrder'
        )));
    }

    public function storeSocialLinks(Request $request)
    {
        $validated = $request->validate([
            'x_profile_url' => ['required', 'string', 'max:255', 'regex:~^https://(?:www\.)?x\.com/[A-Za-z0-9_]{1,15}/?$~i'],
        ], [
            'x_profile_url.regex' => 'Enter an X profile URL such as https://x.com/qHameem.',
        ]);

        $settings = $this->loadSettings();
        $settings['x_profile_url'] = $validated['x_profile_url'];
        $this->saveSettings($settings);

        return back()->with('success', 'X profile link saved successfully.');
    }

    public function aiProviderStatus(Request $request, AiProviderStatusService $aiProviderStatusService)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $snapshots = $request->boolean('refresh', false)
            ? $aiProviderStatusService->refreshSnapshots()
            : $aiProviderStatusService->latestSnapshots();

        return response()->json([
            'providers' => $snapshots,
        ]);
    }

    public function storeAiProviderEnabled(Request $request, AiProviderStatusService $aiProviderStatusService)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validate([
            'provider' => 'required|string|in:groq,gemini,openrouter,cerebras,cloudflare',
            'enabled' => 'required',
        ]);

        $provider = (string) $validated['provider'];
        $enabled = filter_var($request->input('enabled'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        if ($enabled === null) {
            return response()->json(['message' => 'Invalid enabled value.'], 422);
        }

        $settings = $this->loadSettings();
        $aiProviders = is_array($settings['ai_providers'] ?? null) ? $settings['ai_providers'] : [];
        $providerSettings = is_array($aiProviders[$provider] ?? null) ? $aiProviders[$provider] : [];
        $providerSettings['enabled'] = $enabled;
        $aiProviders[$provider] = $providerSettings;
        $settings['ai_providers'] = $aiProviders;

        try {
            $this->saveSettings($settings);
            $aiProviderStatusService->clearCache();

            Log::info('AI provider enabled flag updated by user: '.Auth::id(), [
                'provider' => $provider,
                'enabled' => $enabled,
            ]);

            return response()->json([
                'message' => ucfirst($provider).' was '.($enabled ? 'enabled' : 'disabled').' successfully.',
                'providers' => $aiProviderStatusService->latestSnapshots(),
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to save AI provider enabled flag: '.$e->getMessage(), [
                'provider' => $provider,
                'enabled' => $enabled,
            ]);

            return response()->json(['message' => 'Failed to save AI provider setting.'], 500);
        }
    }

    public function emailTemplates()
    {
        $template = \App\Models\EmailTemplate::where('name', 'product_approved')->first();

        return view('admin.settings.email_templates', compact('template'));
    }

    public function screenshotProviders()
    {
        return redirect()->to(route('admin.settings.index').'#settings-screenshot-provider-debug');
    }

    public function storeEmailTemplates(Request $request)
    {
        Log::info('storeEmailTemplates: Received request data.', ['data' => $request->all()]);

        $rules = [
            'subject' => 'required|string|max:255',
            'body' => 'required|string',
            'is_html' => 'nullable',
            'from_name' => 'nullable|string|max:255',
            'from_email' => 'nullable|email|max:255',
            'reply_to_email' => 'nullable|email|max:255',
        ];
        Log::info('storeEmailTemplates: Validation rules.', ['rules' => $rules]);

        $validator = Validator::make($request->all(), $rules);
        Log::info('storeEmailTemplates: Validation fails status.', ['fails' => $validator->fails()]);

        if ($validator->fails()) {
            Log::error('storeEmailTemplates: Validation failed.', ['errors' => $validator->errors()]);

            return back()->withErrors($validator)->withInput();
        }

        $validatedData = $validator->validated();
        Log::info('storeEmailTemplates: Validated data.', ['validated_data' => $validatedData]);

        $template = \App\Models\EmailTemplate::where('name', 'product_approved')->first();

        if ($template) {
            Log::info('Database connection name: '.\Illuminate\Support\Facades\DB::connection()->getDatabaseName());

            Log::info('Email template attributes before update: ', $template->getAttributes());

            $updateData = $validatedData;
            $updateData['is_html'] = $request->boolean('is_html') ? 1 : 0;
            $updateData['updated_at'] = now();

            Log::info('storeEmailTemplates: Data for raw DB update.', ['update_data' => $updateData]);

            $result = DB::table('email_templates')
                ->where('id', $template->id)
                ->update($updateData);

            Log::info('storeEmailTemplates: Raw DB update result.', ['result' => $result]);

            $updatedTemplate = DB::table('email_templates')->where('id', $template->id)->first();
            Log::info('Email template attributes after update: ', (array) $updatedTemplate);
        } else {
            Log::warning('storeEmailTemplates: Template "product_approved" not found.');
        }

        return back()->with('success', 'Email template updated successfully.');
    }

    public function storeAnalyticsCode(Request $request)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'google_analytics_code' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    if (empty($value)) {
                        return;
                    }

                    if (! preg_match('/<\s*(script|meta|link|noscript)\b/i', $value)) {
                        $fail('The '.$attribute.' must contain valid head HTML such as a <script>, <meta>, <link>, or <noscript> tag.');
                    }
                },
            ],
        ]);

        $settings = [];
        if (Storage::disk('local')->exists('settings.json')) {
            $settings = json_decode(Storage::disk('local')->get('settings.json'), true);
        }

        $settings['google_analytics_code'] = $request->input('google_analytics_code', '');

        try {
            Storage::disk('local')->put('settings.json', json_encode($settings, JSON_PRETTY_PRINT));
            Log::info('Header code injection updated by user: '.Auth::id(), [
                'active' => filled(trim((string) $settings['google_analytics_code'])),
            ]);

            $successMessage = filled(trim((string) $settings['google_analytics_code']))
                ? 'Header code saved successfully. It is now active and will be injected into the <head> of public pages.'
                : 'Header code cleared successfully. No custom code will be injected into the <head> of public pages.';

            return back()->with('success', $successMessage);
        } catch (\Exception $e) {
            Log::error('Failed to save header code injection: '.$e->getMessage());

            return back()->with('error', 'Failed to save header code injection. Please check logs.');
        }
    }

    public function storePremiumProductSpots(Request $request)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'premium_product_spots' => 'required|integer|min:0',
            'premium_launch_price' => 'required|numeric|min:0|max:9999.99',
        ]);

        $settings = [];
        if (Storage::disk('local')->exists('settings.json')) {
            $settings = json_decode(Storage::disk('local')->get('settings.json'), true);
        }

        $settings['premium_product_spots'] = $request->input('premium_product_spots');
        $settings['premium_launch_price_cents'] = (int) round(((float) $request->input('premium_launch_price')) * 100);

        try {
            Storage::disk('local')->put('settings.json', json_encode($settings, JSON_PRETTY_PRINT));
            Log::info('Premium product spots updated by user: '.Auth::id());

            return back()->with('success', 'Premium launch settings saved successfully.');
        } catch (\Exception $e) {
            Log::error('Failed to save premium product spots: '.$e->getMessage());

            return back()->with('error', 'Failed to save premium launch settings. Please check logs.');
        }
    }

    public function storePublishTime(Request $request)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'product_publish_time' => 'required|date_format:H:i',
        ]);

        $settingsPath = 'settings.json';
        $currentSettings = [];

        if (Storage::disk('local')->exists($settingsPath)) {
            $currentSettings = json_decode(Storage::disk('local')->get($settingsPath), true);
        }

        // Ensure default structure if file was just created or empty
        $defaultSettings = [
            'google_analytics_code' => '',
            'premium_product_spots' => 6,
            'premium_launch_price_cents' => PremiumLaunchPricing::DEFAULT_PRICE_CENTS,
            'product_publish_time' => '07:00',
        ];

        $settingsToSave = array_merge($defaultSettings, $currentSettings);
        $settingsToSave['product_publish_time'] = $request->input('product_publish_time');

        try {
            Storage::disk('local')->put($settingsPath, json_encode($settingsToSave, JSON_PRETTY_PRINT));
            Log::info('Product publish time updated by user: '.Auth::id());

            return back()->with('success', 'Product publish time saved successfully.');
        } catch (\Exception $e) {
            Log::error('Failed to save product publish time: '.$e->getMessage());

            return back()->with('error', 'Failed to save product publish time. Please check logs.');
        }
    }

    public function storeAdminSandboxMode(Request $request)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $settings = $this->loadSettings();
        $settings['admin_add_product_sandbox_enabled'] = $request->boolean('admin_add_product_sandbox_enabled');

        try {
            $this->saveSettings($settings);
            Log::info('Admin add-product sandbox mode updated by user: '.Auth::id(), [
                'enabled' => $settings['admin_add_product_sandbox_enabled'],
            ]);

            return back()->with('success', 'Admin sandbox mode saved successfully.');
        } catch (\Exception $e) {
            Log::error('Failed to save admin sandbox mode: '.$e->getMessage());

            return back()->with('error', 'Failed to save admin sandbox mode. Please check logs.');
        }
    }

    public function storeSubmissionSuccessModal(Request $request)
    {
        $settings = $request->validate([
            'submission_modal_enabled' => ['required', 'boolean'],
            'submission_modal_delay' => ['required', 'integer', 'between:0,3600'],
            'submission_modal_title' => [
                'required_if:submission_modal_enabled,1',
                'required_if:submission_modal_action,preview',
                'required_if:submission_modal_ad_type,banner,card,offer',
                'required_with:submission_modal_body',
                'nullable', 'string', 'max:150',
            ],
            'submission_modal_body' => ['nullable', 'string', 'max:5000'],
            'submission_modal_ad_type' => ['required', 'in:none,banner,card,offer'],
            'submission_modal_ad_title' => ['exclude_if:submission_modal_ad_type,none', 'required', 'string', 'max:150'],
            'submission_modal_ad_image' => ['exclude_if:submission_modal_ad_type,none', 'required', 'url:http,https', 'max:2048'],
            'submission_modal_ad_body' => ['exclude_unless:submission_modal_ad_type,card', 'nullable', 'string', 'max:1000'],
            'submission_modal_ad_url' => ['exclude_if:submission_modal_ad_type,none', 'required', 'url:http,https', 'max:2048'],
            'submission_modal_ad_link_label' => ['exclude_unless:submission_modal_ad_type,card,offer', 'required', 'string', 'max:80'],
            'submission_modal_ad_secondary_url' => ['exclude_unless:submission_modal_ad_type,card,offer', 'required_with:submission_modal_ad_secondary_label', 'nullable', 'url:http,https', 'max:2048'],
            'submission_modal_ad_secondary_label' => ['exclude_unless:submission_modal_ad_type,card,offer', 'required_with:submission_modal_ad_secondary_url', 'nullable', 'string', 'max:80'],
            'submission_modal_offer_disclosure' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'string', 'max:100'],
            'submission_modal_offer_highlight' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'string', 'max:150'],
            'submission_modal_offer_benefits' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'string', 'max:1500'],
            'submission_modal_offer_bullet' => ['exclude_unless:submission_modal_ad_type,offer', 'required', 'in:check,circled-check,dot,none'],
            'submission_modal_offer_promo' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'string', 'max:160'],
            'submission_modal_offer_code' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'string', 'max:50'],
            'submission_modal_offer_expiry' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'date_format:Y-m-d'],
            'submission_modal_offer_price' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'string', 'max:150'],
            'submission_modal_offer_footer' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'string', 'max:500'],
            'submission_modal_offer_dismiss' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'string', 'max:50'],
            'submission_modal_offer_accent' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'submission_modal_offer_width' => ['exclude_unless:submission_modal_ad_type,offer', 'required', 'in:compact,wide'],
            'submission_modal_offer_button_width' => ['exclude_unless:submission_modal_ad_type,offer', 'required', 'in:full,auto'],
            'submission_modal_offer_logo_background' => ['exclude_unless:submission_modal_ad_type,offer', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $settings = collect($settings)->mapWithKeys(fn ($value, $key) => [Str::after($key, 'submission_modal_') => $value])->all();
        $settings['enabled'] = $request->boolean('submission_modal_enabled');
        $settings['delay'] = (int) $settings['delay'];

        SubmissionSuccessModalSettings::save($settings);

        if ($request->input('submission_modal_action') === 'preview') {
            return redirect()->route('admin.settings.submission-success-preview', 'free');
        }

        return redirect()->to(route('admin.settings.index').'#settings-submission-success-preview')
            ->with('success', 'Submission success modal saved.');
    }

    public function storeFreeLaunchQueue(Request $request)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'free_launch_queue_months' => 'required|integer|min:0|max:36',
            'weekly_launch_limit' => 'sometimes|required|integer|min:0|max:2147483647',
        ]);

        $settings = $this->loadSettings();
        if ($request->has('weekly_launch_limit')) {
            $settings['weekly_launch_limit'] = $request->integer('weekly_launch_limit');
        }
        $settings['free_launch_queue_months'] = (int) $request->input('free_launch_queue_months');

        try {
            $this->saveSettings($settings);
            Log::info('Free launch queue months updated by user: '.Auth::id(), [
                'months' => $settings['free_launch_queue_months'],
            ]);

            return back()->with('success', 'Launch settings saved successfully.');
        } catch (\Exception $e) {
            Log::error('Failed to save free launch queue setting: '.$e->getMessage());

            return back()->with('error', 'Failed to save free launch queue setting. Please check logs.');
        }
    }

    public function storeToolSettings(Request $request)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'todo_list_tool_slug' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            ],
        ]);

        $settings = $this->loadSettings();
        $toolSettings = app(ToolSettings::class);
        $currentSlug = $toolSettings->slug(ToolSettings::TODO_LIST_KEY);
        $newSlug = Str::slug($request->input('todo_list_tool_slug'));

        $tools = is_array($settings['tools'] ?? null) ? $settings['tools'] : [];
        $todoListToolSettings = is_array($tools[ToolSettings::TODO_LIST_KEY] ?? null)
            ? $tools[ToolSettings::TODO_LIST_KEY]
            : [];

        $legacySlugs = collect($todoListToolSettings['legacy_slugs'] ?? [])
            ->merge([$currentSlug])
            ->map(fn ($value) => Str::slug(trim((string) $value)))
            ->filter()
            ->reject(fn ($value) => $value === $newSlug)
            ->unique()
            ->values()
            ->all();

        $tools[ToolSettings::TODO_LIST_KEY] = array_merge($todoListToolSettings, [
            'slug' => $newSlug,
            'legacy_slugs' => $legacySlugs,
        ]);

        $settings['tools'] = $tools;

        try {
            $this->saveSettings($settings);
            Log::info('Tool slug updated by user: '.Auth::id(), [
                'tool_key' => ToolSettings::TODO_LIST_KEY,
                'previous_slug' => $currentSlug,
                'new_slug' => $newSlug,
            ]);

            return back()->with('success', 'Tool slug saved successfully. The todo tool now lives at /tools/'.$newSlug.'.');
        } catch (\Exception $e) {
            Log::error('Failed to save tool settings: '.$e->getMessage());

            return back()->with('error', 'Failed to save tool settings. Please check logs.');
        }
    }

    public function storeFooterEmbedCodes(Request $request)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'footer_badge_embed_codes' => 'nullable|array',
            'footer_badge_embed_codes.*' => 'nullable|string|max:20000',
            'footer_badge_embed_dofollow' => 'nullable|array',
            'footer_badge_embed_dofollow.*' => 'nullable|boolean',
        ]);

        $settings = [];
        if (Storage::disk('local')->exists('settings.json')) {
            $settings = json_decode(Storage::disk('local')->get('settings.json'), true);
        }

        $submittedCodes = $request->input('footer_badge_embed_codes', []);
        $submittedDofollow = $request->input('footer_badge_embed_dofollow', []);
        $footerBadges = collect($submittedCodes)
            ->map(fn ($code, $index) => [
                'code' => trim((string) $code),
                'dofollow' => filter_var($submittedDofollow[$index] ?? false, FILTER_VALIDATE_BOOLEAN),
            ])
            ->filter(fn (array $badge) => $badge['code'] !== '')
            ->values();

        $settings['footer_badge_embed_codes'] = $footerBadges->pluck('code')->all();
        $settings['footer_badge_embed_dofollow'] = $footerBadges->pluck('dofollow')->all();

        try {
            Storage::disk('local')->put('settings.json', json_encode($settings, JSON_PRETTY_PRINT));
            Log::info('Footer embed codes updated by user: '.Auth::id());

            return back()->with('success', 'Footer embed codes saved successfully.');
        } catch (\Exception $e) {
            Log::error('Failed to save footer embed codes: '.$e->getMessage());

            return back()->with('error', 'Failed to save footer embed codes. Please check logs.');
        }
    }

    public function storeBadgeEmbedCode(Request $request)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'badge_embed_code' => 'nullable|string|max:20000',
        ]);

        $settings = $this->loadSettings();
        $badgeEmbedCode = trim((string) $request->input('badge_embed_code', ''));

        if ($badgeEmbedCode === '') {
            unset($settings['badge_embed_code']);
        } else {
            $settings['badge_embed_code'] = $badgeEmbedCode;
        }

        try {
            $this->saveSettings($settings);
            Log::info('Badge embed code updated by user: '.Auth::id());

            return back()->with('success', 'Badge share code saved successfully.');
        } catch (\Exception $e) {
            Log::error('Failed to save badge embed code: '.$e->getMessage());

            return back()->with('error', 'Failed to save badge share code. Please check logs.');
        }
    }

    /**
     * Handle the database export request.
     */
    public function exportDatabase()
    {
        // Ensure only admins can access this. Middleware should also protect the route.
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $dbName = DB::connection()->getDatabaseName();
            $dbUser = DB::connection()->getConfig('username');
            $dbPassword = DB::connection()->getConfig('password');
            $dbHost = DB::connection()->getConfig('host');
            $dbPort = DB::connection()->getConfig('port');
            $dbDriver = DB::connection()->getConfig('driver');

            $timestamp = Carbon::now()->format('Y-m-d_H-i-s');
            $filename = "backup-{$dbName}-{$timestamp}.sql";
            // Path relative to the storage disk's root (e.g., storage/app/ if disk is 'local')
            $storageDiskRelativePath = 'temp_backups';
            $fullStorageDiskPathWithFile = $storageDiskRelativePath.'/'.$filename;

            // Ensure temp directory exists on the 'local' disk (storage/app/temp_backups)
            if (! Storage::disk('local')->exists($storageDiskRelativePath)) {
                Storage::disk('local')->makeDirectory($storageDiskRelativePath);
            }

            $command = [];
            $envVars = [];

            if ($dbDriver === 'mysql') {
                $mysqldumpPath = config('backup.binaries.mysqldump');
                $command = [
                    $mysqldumpPath,
                    "--host={$dbHost}",
                    "--port={$dbPort}",
                    "--user={$dbUser}",
                    $dbName,
                ];
                if ($dbPassword) { // Only add password if it's set
                    $envVars['MYSQL_PWD'] = $dbPassword;
                }
            } elseif ($dbDriver === 'pgsql') {
                $command = [
                    'pg_dump',
                    "--host={$dbHost}",
                    "--port={$dbPort}",
                    "--username={$dbUser}",
                    $dbName,
                ];
                $envVars['PGPASSWORD'] = $dbPassword;
            } elseif ($dbDriver === 'sqlite') {
                $sqlite3Path = config('backup.binaries.sqlite3');
                $command = [$sqlite3Path, $dbName, '.dump'];
            } else {
                Log::error("Database export failed: Unsupported database driver '{$dbDriver}'.");

                return back()->with('error', 'Database export failed: Unsupported database driver.');
            }

            // The $command array was for an older approach and is not used by Process for output redirection.
            // The $processCommand array is correctly built below for Process.
            // Lines for adding '>' and $fullPath to $command are removed.

            // For Windows, command might need to be `cmd /C "actual command > file"`
            // For simplicity, assuming Unix-like environment for direct redirection.
            // A more robust way is to pipe output within Process if direct redirection is problematic.
            // However, Process component handles command arrays well. Let's try direct.
            // If direct redirection `>` in command array fails, we'll pipe output.

            // Reconstruct command for Process if it includes redirection
            // Process component does not handle shell redirection (>) directly in the array.
            // We need to either pipe the output or use shell_exec (less safe) or write to file via Process output.

            // Let's use Process and get output, then write to file.
            if ($dbDriver === 'mysql') {
                $mysqldumpPath = config('backup.binaries.mysqldump');
                $processCommand = [
                    $mysqldumpPath,
                    "--host={$dbHost}",
                    "--port={$dbPort}",
                    "--user={$dbUser}",
                ];
                // It's generally safer to use MYSQL_PWD for passwords with mysqldump via Process
                // rather than --password=... directly in the command for some versions/setups.
                // The $envVars['MYSQL_PWD'] = $dbPassword; approach is good.
                // If $dbPassword is null/empty, MYSQL_PWD should not be set or mysqldump might prompt.
                // The original code for $envVars was correct.
                $processCommand[] = $dbName;

            } elseif ($dbDriver === 'pgsql') {
                $pgdumpPath = config('backup.binaries.pg_dump');
                $processCommand = [
                    $pgdumpPath,
                    "--host={$dbHost}",
                    "--port={$dbPort}",
                    "--username={$dbUser}",
                    $dbName,
                ];
                // PGPASSWORD is set via environment variable for pg_dump
            } elseif ($dbDriver === 'sqlite') {
                $sqlite3Path = config('backup.binaries.sqlite3');
                $processCommand = [$sqlite3Path, $dbName, '.dump'];
            } else {
                // This case was already handled above, but as a safeguard for $processCommand
                throw new \Exception("Unsupported database driver for Process command: {$dbDriver}");
            }

            $process = new Process($processCommand, null, $envVars);
            $process->run();

            if (! $process->isSuccessful()) {
                Log::error('Database export failed (mysqldump/pg_dump/sqlite3): '.$process->getErrorOutput());
                throw new ProcessFailedException($process);
            }

            // Write the successful output to the file on the 'local' disk
            Storage::disk('local')->put($fullStorageDiskPathWithFile, $process->getOutput());

            // Log success *after* file is written
            Log::info('Database export process successful for user: '.Auth::id().". File: {$filename} stored at {$fullStorageDiskPathWithFile}");

            $headers = [
                'Content-Type' => 'application/sql',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ];

            // Get the absolute path for response()->download() using the disk's path method
            $absolutePathToFile = Storage::disk('local')->path($fullStorageDiskPathWithFile);

            if (Storage::disk('local')->exists($fullStorageDiskPathWithFile)) {
                return response()->download($absolutePathToFile, $filename, $headers)->deleteFileAfterSend(true);
            } else {
                Log::error("Database export failed: File not found for download at disk path {$fullStorageDiskPathWithFile} (absolute: {$absolutePathToFile})");

                return back()->with('error', 'Database export failed: Backup file could not be created or found for download.');
            }

        } catch (\Exception $e) {
            Log::error('Database export failed for user: '.Auth::id().'. Error: '.$e->getMessage());

            return back()->with('error', 'Database export failed. Please check the logs. Error: '.$e->getMessage());
        }
    }

    public function sendTestEmail(Request $request)
    {
        $request->validate([
            'recipient_email' => 'required|email',
        ]);

        $recipientEmail = $request->input('recipient_email');

        try {
            \Illuminate\Support\Facades\Mail::raw('This is a test email from your application.', function ($message) use ($recipientEmail) {
                $message->to($recipientEmail)
                    ->subject('Test Email');
            });

            return response()->json(['message' => 'Test email sent successfully to '.$recipientEmail]);
        } catch (\Exception $e) {
            Log::error('Test email failed: '.$e->getMessage());

            return response()->json(['message' => 'Failed to send test email. Please check your mail configuration and logs. Error: '.$e->getMessage()], 500);
        }
    }

    public function storeBadgeImage(Request $request)
    {
        if (! Auth::check() || ! Auth::user()->hasRole('admin')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'badge_image_svg' => 'nullable|file|mimes:svg|max:2048',
            'badge_image_png' => 'nullable|file|mimes:png|max:2048',
        ]);

        if (! $request->hasFile('badge_image_svg') && ! $request->hasFile('badge_image_png')) {
            return back()
                ->withErrors(['badge_image_svg' => 'Upload an SVG, a PNG, or both.'])
                ->withInput();
        }

        try {
            $settings = $this->loadSettings();
            $uploadedFormats = [];

            if ($request->hasFile('badge_image_svg')) {
                $svgFile = $request->file('badge_image_svg');
                $svgFile->move(public_path('images'), 'badge.svg');
                $settings['badge_image_svg_url'] = url('/images/badge.svg');
                $uploadedFormats[] = 'SVG';
            }

            if ($request->hasFile('badge_image_png')) {
                $pngFile = $request->file('badge_image_png');
                $pngFile->move(public_path('images'), 'badge.png');
                $settings['badge_image_png_url'] = url('/images/badge.png');
                $settings['badge_image_webp_url'] = $this->generateBadgeWebpFromPng(public_path('images/badge.png'));
                $uploadedFormats[] = 'PNG';
                $uploadedFormats[] = 'WEBP';
            }

            $settings['badge_image_url'] = $settings['badge_image_svg_url']
                ?? $settings['badge_image_png_url']
                ?? ($settings['badge_image_url'] ?? url('/images/badge.png'));

            $this->saveSettings($settings);

            Log::info('Badge image updated by user: '.Auth::id(), [
                'badge_image_svg_url' => $settings['badge_image_svg_url'] ?? null,
                'badge_image_png_url' => $settings['badge_image_png_url'] ?? null,
                'badge_image_webp_url' => $settings['badge_image_webp_url'] ?? null,
            ]);

            return back()->with('success', 'Badge asset upload saved for: '.implode(' and ', $uploadedFormats).'.');
        } catch (\Exception $e) {
            Log::error('Failed to upload badge image: '.$e->getMessage());

            return back()->with('error', 'Failed to upload badge image. Please check logs.');
        }
    }

    private function normalizeFooterBadgeEmbedCodes(mixed $embedCodes): array
    {
        if (is_string($embedCodes)) {
            $embedCodes = [$embedCodes];
        }

        if (! is_array($embedCodes)) {
            return [];
        }

        return collect($embedCodes)
            ->map(fn ($code) => trim((string) $code))
            ->filter()
            ->values()
            ->all();
    }

    private function normalizeFooterBadgeEmbedDofollow(mixed $dofollowFlags, int $badgeCount): array
    {
        if (! is_array($dofollowFlags)) {
            $dofollowFlags = [];
        }

        return collect(range(0, max(0, $badgeCount - 1)))
            ->map(fn ($index) => filter_var($dofollowFlags[$index] ?? false, FILTER_VALIDATE_BOOLEAN))
            ->take($badgeCount)
            ->all();
    }

    private function loadSettings(): array
    {
        if (! Storage::disk('local')->exists('settings.json')) {
            return [];
        }

        return json_decode(Storage::disk('local')->get('settings.json'), true) ?: [];
    }

    private function saveSettings(array $settings): void
    {
        Storage::disk('local')->put('settings.json', json_encode($settings, JSON_PRETTY_PRINT));
    }

    private function generateBadgeWebpFromPng(string $pngPath): string
    {
        $imageManager = new ImageManager(new GdDriver);
        $webpPath = public_path('images/badge.webp');

        $image = $imageManager->read($pngPath);

        file_put_contents($webpPath, (string) $image->encode(new WebpEncoder(85)));

        return url('/images/badge.webp');
    }
}
