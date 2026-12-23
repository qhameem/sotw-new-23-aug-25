<?php

namespace App\Services;

use App\Mail\BadgeWarningMail;
use App\Models\BadgeVerificationAttempt;
use App\Models\Product;
use App\Models\User;
use App\Notifications\BadgeVerificationFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BadgeVerificationManager
{
    public function __construct(private BadgeService $badgeService) {}

    public function verify(Product $product, string $trigger, ?User $admin = null, ?string $requestIp = null): array
    {
        return Cache::lock('badge-check:'.$product->id, 120)->get(function () use ($product, $trigger, $admin, $requestIp) {
            $product->refresh();
            if ($trigger !== 'owner' && $product->badgeChecksPaused()) {
                return ['verified' => false, 'message' => 'The owner must request badge reverification.'];
            }

            $result = $this->badgeService->verifyPlacementUrl($product->badge_placement_url ?: $product->link);

            return $this->record($product, $result, $trigger, $admin, $requestIp);
        }) ?: ['verified' => false, 'message' => 'A check is already running. Try again shortly.'];
    }

    public function record(Product $product, array $result, string $trigger, ?User $admin = null, ?string $requestIp = null): array
    {
        $verified = (bool) ($result['verified'] ?? false);
        $wasPublished = (bool) $product->is_published;

        BadgeVerificationAttempt::create([
            'product_id' => $product->id,
            'triggered_by_user_id' => $admin?->id,
            'trigger' => $trigger,
            'url' => $product->badge_placement_url ?: $product->link,
            'verified' => $verified,
            'http_status' => $result['http_status'] ?? null,
            'response_hash' => $result['response_hash'] ?? null,
            'matched_element' => $result['matched_element'] ?? null,
            'message' => $result['message'] ?? null,
            'request_ip' => $requestIp,
            'checked_at' => now(),
        ]);

        if ($verified) {
            $product->update([
                'badge_verified' => true,
                'badge_verified_at' => now(),
                'badge_consecutive_failures' => 0,
                'badge_warning_sent_at' => null,
                'badge_reminder_day' => 0,
                'badge_next_check_at' => null,
            ]);

            return $result;
        }

        $product->update([
            'badge_verified' => false,
            'badge_consecutive_failures' => min(((int) $product->badge_consecutive_failures) + 1, 4294967295),
        ]);

        if ($trigger === 'automatic') {
            User::role('admin')->each(function (User $admin) use ($product, $result) {
                $admin->notify(new BadgeVerificationFailed(
                    $product->id,
                    $product->name,
                    $product->badge_placement_url ?: $product->link,
                    $result['message'] ?? 'Unknown verification failure.',
                    $result['reason'] ?? null,
                    $result['http_status'] ?? null,
                ));
            });
        }

        if (! $wasPublished && ! in_array($trigger, ['pre_publish_manual', 'owner'], true)
            && ($trigger !== 'automatic' || $product->badge_warning_sent_at)
            && ! $product->badgeChecksPaused()) {
            $this->warnOwner($product, $result['message'] ?? null);
        }

        Log::warning('Badge verification failed.', [
            'product_id' => $product->id,
            'trigger' => $trigger,
            'was_published' => $wasPublished,
            'message' => $result['message'] ?? null,
        ]);

        $result['was_published'] = $wasPublished;

        return $result;
    }

    private function warnOwner(Product $product, ?string $message): void
    {
        $now = now();
        $start = $product->badge_warning_sent_at;
        $day = $start ? null : 0;
        $next = $now->copy()->addHour();
        if ($product->published_at?->gt($now)) {
            $next = $next->min($product->published_at);
        }
        if ($start) {
            foreach ([3, 7, Product::FINAL_BADGE_REMINDER] as $milestone) {
                $due = $start->copy()->addDays($milestone);
                if ($due->gt($now)) {
                    $next = $next->min($due);
                    break;
                }
                if ($milestone > $product->badge_reminder_day) {
                    $day = $milestone;
                }
            }
        }

        if ($day !== null && $product->user?->email) {
            try {
                $sent = Mail::to($product->user->email)->send(new BadgeWarningMail($product, false, $message, $day));
                if ($sent === null && ! Mail::isFake()) {
                    throw new \RuntimeException('Badge warning was not sent.');
                }
                $product->badge_warning_sent_at = $start ?? $now;
                $product->badge_reminder_day = $day;
            } catch (\Throwable $e) {
                Log::error('Failed to send badge verification failure email.', [
                    'product_id' => $product->id, 'day' => $day, 'error' => $e->getMessage(),
                ]);
            }
        }

        $product->badge_next_check_at = $product->badgeChecksPaused() ? null : $next;
        $product->save();
    }
}
