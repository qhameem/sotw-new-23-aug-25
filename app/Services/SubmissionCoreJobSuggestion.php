<?php

namespace App\Services;

use App\Models\ProductSubmissionDraft;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class SubmissionCoreJobSuggestion
{
    public function forSubmission(string $link, ?User $user, mixed $draftUuid, mixed $generation = null): ?array
    {
        $draft = null;
        if (! is_array($generation) && $user && is_string($draftUuid) && strlen($draftUuid) === 36) {
            $draft = ProductSubmissionDraft::query()
                ->forUser($user)->where('uuid', $draftUuid)->where('link', $link)->first();
        }

        return $this->fromGenerationOrDraft($generation, $link, $draft);
    }

    public function forDraft(?string $link, ProductSubmissionDraft $draft): ?array
    {
        $generation = $link === null ? null : Cache::get('product_listing:'.hash('sha256', $link));

        return $this->fromGenerationOrDraft($generation, $link, $draft);
    }

    private function fromGenerationOrDraft(mixed $generation, ?string $link, ?ProductSubmissionDraft $draft): ?array
    {
        if (is_array($generation)) {
            return $generation['core_job_suggestion'] ?? null;
        }

        return $draft?->link === $link ? ($draft?->payload['core_job_suggestion'] ?? null) : null;
    }
}
