<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AiProviderRoutingService;
use App\Services\OutputValidator;
use App\Services\TaglineRewriterService;
use App\Services\ProductRegenerationLimiter;
use App\Support\PublicUrlGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TaglineController extends Controller
{
    public function generate(Request $request, ProductRegenerationLimiter $limiter, TaglineRewriterService $rewriter, AiProviderRoutingService $router)
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'description' => 'required|string|max:5000',
            'url' => 'required|url',
            'draft_uuid' => 'required|string|size:36',
            'provider' => 'nullable|string|in:gemini,groq,cloudflare,openrouter,cerebras',
        ]);
        $provider = $validated['provider'] ?? null;
        if ($provider && (! $request->user() || ! $request->user()->is_admin())) {
            abort(403, 'Only administrators may choose an AI model.');
        }
        $regeneration = $limiter->consume($request->user(), $validated['draft_uuid'], 'tagline');

        try {
            $url = PublicUrlGuard::sanitizePublicHttpUrl((string) $request->input('url'));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        try {
            $tagline = $rewriter->rewriteFromFacts(
                $validated['name'] ?? 'the product',
                ['description' => $validated['description']],
                provider: $provider ?? 'gemini',
            );
            if ($tagline === null) {
                throw new \RuntimeException('No valid tagline was generated.');
            }

            $usedProvider = $rewriter->listingProvider();

            return response()->json([
                'tagline' => $tagline,
                'tagline_detailed' => $tagline,
                'regeneration' => $regeneration,
                'ai_provider' => $usedProvider,
                'ai_provider_label' => $usedProvider ? $router->providerLabel($usedProvider) : null,
                'ai_model' => $usedProvider ? $router->modelFor($usedProvider) : null,
            ]);

        } catch (\Exception $e) {
            Log::error('AI tagline generation failed, falling back to metadata.', ['error' => $e->getMessage()]);

            return $provider
                ? response()->json(['error' => 'The selected AI model could not generate a tagline.'], 422)
                : $this->fallbackToMetadata($url, $regeneration);
        }
    }

    private function fallbackToMetadata(string $url, array $regeneration)
    {
        try {
            $response = Http::get($url);
            $html = $response->body();

            $doc = new \DOMDocument;
            @$doc->loadHTML($html);

            $titleNode = $doc->getElementsByTagName('title')->item(0);
            $title = $titleNode ? $titleNode->nodeValue : '';

            $description = '';
            $metas = $doc->getElementsByTagName('meta');
            for ($i = 0; $i < $metas->length; $i++) {
                $meta = $metas->item($i);
                if (strtolower($meta->getAttribute('name')) == 'description') {
                    $description = $meta->getAttribute('content');
                }
            }

            $validator = app(OutputValidator::class);
            foreach ([$title, $description] as $candidate) {
                $tagline = \Illuminate\Support\Str::squish($candidate);
                if ($validator->text('generated_tagline', $tagline) === []) {
                    return response()->json([
                        'tagline' => $tagline,
                        'tagline_detailed' => $tagline,
                        'regeneration' => $regeneration,
                    ]);
                }
            }

            return response()->json(['error' => 'No valid tagline was found.'], 422);
        } catch (\Exception $e) {
            Log::error('Failed to fetch metadata for tagline fallback.', ['url' => $url, 'error' => $e->getMessage()]);

            return response()->json(['error' => 'Failed to fetch metadata.'], 500);
        }
    }
}
