<?php

namespace App\Jobs;

use App\Models\NewsletterSubscriber;
use App\Services\EmailOctopusNewsletterService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshNewsletterStatus implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(public int $subscriberId) {}

    public function uniqueId(): string
    {
        return (string) $this->subscriberId;
    }

    public function handle(EmailOctopusNewsletterService $service): void
    {
        $subscriber = NewsletterSubscriber::find($this->subscriberId);
        if (! $subscriber?->provider_contact_id || ! in_array($subscriber->status, ['confirmed', 'synced'], true)) {
            return;
        }

        $confirmed = $service->isConfirmed($subscriber->provider_contact_id);
        NewsletterSubscriber::whereKey($subscriber->id)
            ->where('synced_at', $subscriber->synced_at)
            ->where('status', $subscriber->status)
            ->update(['status' => $confirmed ? 'confirmed' : 'synced', 'synced_at' => now()]);
    }
}
