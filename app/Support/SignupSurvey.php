<?php

namespace App\Support;

use App\Models\Product;
use App\Models\StartupDirectory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SignupSurvey
{
    public static function captureVisit(Request $request): void
    {
        if ($request->session()->has('signup_visit') || $request->user()) {
            return;
        }

        $host = parse_url((string) $request->header('referer'), PHP_URL_HOST);
        $visit = ['referrer' => $host && $host !== $request->getHost() ? Str::substr($host, 0, 255) : null];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $key) {
            $value = $request->query($key);
            if (is_string($value)) {
                $visit[$key] = Str::substr($value, 0, 150);
            }
        }
        $request->session()->put('signup_visit', array_filter($visit));
    }

    public static function signedIn(User $user): void
    {
        if ($user->wasRecentlyCreated) {
            DB::table('signup_surveys')->insert([
                'user_id' => $user->id,
                'attribution' => json_encode(session()->pull('signup_visit', []), JSON_INVALID_UTF8_SUBSTITUTE),
            ]);
        }

        if ($user->wasRecentlyCreated || DB::table('signup_surveys')->where('user_id', $user->id)->whereNull('shown_at')->exists()) {
            session()->put('signup_survey', $user->id);
        }
    }

    public static function sourceDomains(Collection $options): array
    {
        $names = $options->reject(fn ($option) => $option->is_other || filled($option->domain ?? null))->pluck('label');
        $products = Product::where('is_published', true)->where('approved', true)
            ->whereIn('name', $names)->pluck('link', 'name');
        $directories = StartupDirectory::whereIn('name', $names)->pluck('website_url', 'name');

        return $products->merge($directories)->mapWithKeys(fn ($url, $label) => [
            Str::lower($label) => Str::lower(parse_url((string) $url, PHP_URL_HOST) ?: ''),
        ])->filter()->all();
    }

    public static function options(User $user): Collection
    {
        if (session('signup_survey') !== $user->id || blank($user->name)) {
            return collect();
        }

        $options = DB::table('signup_sources')->where('active', true)->orderBy('is_other')->orderBy('position')->orderBy('id')->get();
        session()->forget('signup_survey');
        if ($options->isEmpty() || ! DB::table('signup_surveys')->where('user_id', $user->id)->whereNull('shown_at')->update(['shown_at' => now()])) {
            return collect();
        }

        return $options;
    }
}
