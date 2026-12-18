<?php

return [

    'search_console' => [
        'property' => env('GSC_PROPERTY', 'sc-domain:softwareontheweb.com'),
        'credentials' => env('GSC_CREDENTIALS_PATH'),
    ],

    'maxmind' => [
        'city_database' => env('MAXMIND_CITY_DATABASE', storage_path('app/private/GeoLite2-City.mmdb')),
    ],

    // Trusted renderer that isolates browser requests from private networks.
    'launch_readiness' => [
        'renderer_url' => env('LAUNCH_READINESS_RENDERER_URL'),
        'browserless_token' => env('LAUNCH_READINESS_BROWSERLESS_TOKEN'),
    ],


    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'ahrefs' => [
        'api_key' => env('AHREFS_API_KEY'),
    ],

    'firecrawl' => [
        'enabled' => env('FIRECRAWL_ENABLED', false),
        'api_key' => env('FIRECRAWL_API_KEY'),
        'timeout' => (int) env('FIRECRAWL_TIMEOUT', 20),
        'cache_minutes' => (int) env('FIRECRAWL_CACHE_MINUTES', 1440),
        'min_characters' => (int) env('FIRECRAWL_MIN_CHARACTERS', 300),
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'emailoctopus' => [
        'api_key' => env('EMAILOCTOPUS_API_KEY'),
        'list_id' => env('EMAILOCTOPUS_LIST_ID'),
        'base_url' => env('EMAILOCTOPUS_API_BASE_URL', 'https://emailoctopus.com/api/1.6'),
        'timeout' => (int) env('EMAILOCTOPUS_API_TIMEOUT', 10),
    ],

    'google' => [
        'api_key' => env('GOOGLE_API_KEY'),
        'gemini_model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'gemini_base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'gemini_timeout' => (int) env('GEMINI_TIMEOUT', 30),
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'tool_redirect' => env('GOOGLE_TOOL_REDIRECT_URI'),
    ],

    'google_indexing' => [
        'enabled' => env('GOOGLE_INDEXING_ENABLED', false),
        'service_account_json_path' => env('GOOGLE_INDEXING_SERVICE_ACCOUNT_JSON_PATH'),
        'service_account_json' => env('GOOGLE_INDEXING_SERVICE_ACCOUNT_JSON'),
        'timeout' => (int) env('GOOGLE_INDEXING_TIMEOUT', 10),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'builtwith' => [
        'api_key' => env('BUILTWITH_API_KEY'),
    ],

    'wappalyzer' => [
        'api_key' => env('WAPPALYZER_API_KEY'),
    ],

    'groq' => [
        'key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-120b'),
        'base_url' => env('GROQ_BASE_URL', 'https://api.groq.com/openai/v1'),
    ],

    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'model' => env('OPENROUTER_MODEL', 'openrouter/free'),
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'timeout' => (int) env('OPENROUTER_TIMEOUT', 45),
    ],

    'cerebras' => [
        'key' => env('CEREBRAS_API_KEY'),
        'model' => env('CEREBRAS_MODEL', 'gpt-oss-120b'),
        'base_url' => env('CEREBRAS_BASE_URL', 'https://api.cerebras.ai/v1'),
        'timeout' => (int) env('CEREBRAS_TIMEOUT', 30),
    ],

    'cloudflare_ai' => [
        'api_token' => env('CLOUDFLARE_AI_API_TOKEN'),
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
        'model' => env('CLOUDFLARE_AI_MODEL', '@cf/meta/llama-3.1-8b-instruct-fp8-fast'),
        'base_url' => env('CLOUDFLARE_AI_BASE_URL', 'https://api.cloudflare.com/client/v4/accounts'),
        'timeout' => (int) env('CLOUDFLARE_AI_TIMEOUT', 45),
    ],

    'ai_tagline' => [
        'timeout' => (int) env('AI_TAGLINE_TIMEOUT', 15),
        'max_description_characters' => (int) env('AI_TAGLINE_MAX_DESCRIPTION_CHARACTERS', 1000),
        'max_context_characters' => (int) env('AI_TAGLINE_MAX_CONTEXT_CHARACTERS', 2000),
        'max_output_tokens' => (int) env('AI_TAGLINE_MAX_OUTPUT_TOKENS', 120),
        'cache_minutes' => (int) env('AI_TAGLINE_CACHE_MINUTES', 1440),
    ],

    'indexnow' => [
        'enabled' => env('INDEXNOW_ENABLED', false),
        'key' => env('INDEXNOW_KEY'),
        'endpoint' => env('INDEXNOW_ENDPOINT', 'https://api.indexnow.org/indexnow'),
        'timeout' => (int) env('INDEXNOW_TIMEOUT', 10),
    ],

    'screenshot' => [
        'providers' => array_values(array_filter(array_map(
            static fn (string $provider): string => trim(strtolower($provider)),
            explode(',', (string) env('SCREENSHOT_PROVIDERS', 'snaprender,screenshotbase,apiflash,screenshotone,microlink'))
        ))),
        'timeout' => (int) env('SCREENSHOT_TIMEOUT', 30),
        'width' => (int) env('SCREENSHOT_WIDTH', 1440),
        'height' => (int) env('SCREENSHOT_HEIGHT', 900),
        'node_binary' => env('BROWSERSHOT_NODE_BINARY'),
        'chrome_path' => env('BROWSERSHOT_CHROME_PATH'),
        'home' => env('PUPPETEER_HOME'),
        'cache_dir' => env('PUPPETEER_CACHE_DIR'),
        'apiflash' => [
            'base_url' => env('APIFLASH_BASE_URL', 'https://api.apiflash.com/v1/urltoimage'),
            'access_key' => env('APIFLASH_ACCESS_KEY'),
            'free_limit' => (int) env('APIFLASH_FREE_LIMIT', 100),
            'free_period' => env('APIFLASH_FREE_PERIOD', 'monthly'),
            'weight' => (int) env('APIFLASH_WEIGHT', (int) env('APIFLASH_FREE_LIMIT', 100)),
        ],
        'screenshotone' => [
            'base_url' => env('SCREENSHOTONE_BASE_URL', 'https://api.screenshotone.com/take'),
            'access_key' => env('SCREENSHOTONE_ACCESS_KEY'),
            'signing_key' => env('SCREENSHOTONE_SIGNING_KEY'),
            'free_limit' => (int) env('SCREENSHOTONE_FREE_LIMIT', 100),
            'free_period' => env('SCREENSHOTONE_FREE_PERIOD', 'monthly'),
            'weight' => (int) env('SCREENSHOTONE_WEIGHT', (int) env('SCREENSHOTONE_FREE_LIMIT', 100)),
        ],
        'snaprender' => [
            'base_url' => env('SNAPRENDER_BASE_URL', 'https://app.snap-render.com/v1/screenshot'),
            'api_key' => env('SNAPRENDER_API_KEY'),
            'free_limit' => (int) env('SNAPRENDER_FREE_LIMIT', 500),
            'free_period' => env('SNAPRENDER_FREE_PERIOD', 'monthly'),
            'weight' => (int) env('SNAPRENDER_WEIGHT', (int) env('SNAPRENDER_FREE_LIMIT', 500)),
        ],
        'microlink' => [
            'base_url' => env('MICROLINK_BASE_URL', 'https://api.microlink.io'),
            'api_key' => env('MICROLINK_API_KEY'),
            'free_limit' => (int) env('MICROLINK_FREE_LIMIT', 50),
            'free_period' => env('MICROLINK_FREE_PERIOD', 'daily'),
            'free_no_key' => filter_var(env('MICROLINK_FREE_NO_KEY', true), FILTER_VALIDATE_BOOL),
            'weight' => (int) env('MICROLINK_WEIGHT', (int) env('MICROLINK_FREE_LIMIT', 50)),
        ],
        'screenshotbase' => [
            'base_url' => env('SCREENSHOTBASE_BASE_URL', 'https://api.screenshotbase.com/v1'),
            'api_key' => env('SCREENSHOTBASE_API_KEY'),
            'free_limit' => (int) env('SCREENSHOTBASE_FREE_LIMIT', 300),
            'free_period' => env('SCREENSHOTBASE_FREE_PERIOD', 'monthly'),
            'weight' => (int) env('SCREENSHOTBASE_WEIGHT', (int) env('SCREENSHOTBASE_FREE_LIMIT', 300)),
        ],
    ],

];
