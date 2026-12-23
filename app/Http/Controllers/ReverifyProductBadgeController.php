<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\BadgeVerificationManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReverifyProductBadgeController
{
    public function __invoke(Request $request, Product $product, BadgeVerificationManager $manager): RedirectResponse
    {
        abort_unless($request->user()->is($product->user), 403);
        abort_unless($product->submission_type === 'badge' && ! $product->is_published, 404);

        $result = $manager->verify($product, 'owner', $request->user(), $request->ip());

        return back()->with('badge_status', $result['verified']
            ? 'Badge verified. Your listing can proceed through normal publication checks.'
            : ($result['message'] ?? 'Verification failed. Fix the badge and try again.'));
    }
}
