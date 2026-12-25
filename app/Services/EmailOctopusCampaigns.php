<?php

namespace App\Services;

use App\Models\NewsletterIssue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmailOctopusCampaigns
{
    public function sync(NewsletterIssue $issue, ?string $id): void
    {
        $id ??= $issue->campaign_id;
        $key = config('services.emailoctopus.api_key');
        $list = config('services.emailoctopus.list_id');
        if (! $key || ! $list || ! $issue->approved_at || ($issue->campaign_id && $issue->campaign_id !== $id)) {
            throw ValidationException::withMessages(['campaign_id' => 'Check approval, campaign ID and EmailOctopus credentials.']);
        }
        $client = Http::baseUrl('https://api.emailoctopus.com')->withToken($key)
            ->acceptJson()->withoutRedirecting()->timeout(12);
        if (! $id) {
            $matches = collect($client->get('campaigns', ['limit' => 100])->throw()->json('data'))
                ->where('status', 'sent')->where('name', $issue->campaignName())->where('subject', $issue->content['subject']);
            if ($matches->count() !== 1) {
                throw ValidationException::withMessages(['campaign_id' => 'No unique match in the latest 100 campaigns. Enter the sent campaign ID.']);
            }
            $id = $matches->first()['id'] ?? null;
        }
        if (! Str::isUuid($id) || NewsletterIssue::where('campaign_id', $id)->whereKeyNot($issue->id)->exists()) {
            throw ValidationException::withMessages(['campaign_id' => 'Invalid or already linked campaign ID.']);
        }
        $campaign = $client->get("campaigns/$id")->throw()->json();
        if (($campaign['status'] ?? null) !== 'sent' || ($campaign['subject'] ?? null) !== $issue->content['subject']
            || ($campaign['name'] ?? null) !== $issue->campaignName() || ($campaign['to'] ?? []) !== [$list]
            || empty($campaign['sent_at']) || Carbon::parse($campaign['sent_at'])->lt($issue->approved_at)) {
            throw ValidationException::withMessages(['campaign_id' => 'Use the sent campaign with this issue’s name, subject and configured list.']);
        }
        $summary = $client->get("campaigns/$id/reports/summary")->throw()->json();
        $links = $client->get("campaigns/$id/reports/links")->throw()->json('data');
        if (! isset($summary['sent']) || ! is_array($links)) {
            throw new \UnexpectedValueException('Invalid EmailOctopus report');
        }
        $issue->getConnection()->transaction(function () use ($issue, $id, $campaign, $summary, $links) {
            $current = NewsletterIssue::lockForUpdate()->findOrFail($issue->id);
            abort_unless($current->revision === $issue->revision && $current->approved_at, 409);
            $current->update(['campaign_id' => $id, 'sent_at' => Carbon::parse($campaign['sent_at'])->utc(),
                'synced_at' => now(), 'report' => compact('summary', 'links'), 'revision' => $current->revision + 1]);
        });
    }
}
