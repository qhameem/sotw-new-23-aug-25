<?php

namespace App\Services;

use App\Models\NewsletterSubscriber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use RuntimeException;

class EmailOctopusNewsletterService
{
    /** @return array{id: string, confirmed: bool} */
    public function subscribe(NewsletterSubscriber $localSubscriber): array
    {
        $apiKey = (string) config('services.emailoctopus.api_key');
        $listId = (string) config('services.emailoctopus.list_id');

        if ($apiKey === '' || $listId === '') {
            throw new RuntimeException('EmailOctopus API key or list ID is not configured.');
        }

        $payload = array_filter([
            'api_key' => $apiKey,
            'email_address' => $localSubscriber->email,
            'fields' => $localSubscriber->first_name
                ? ['FirstName' => $localSubscriber->first_name]
                : null,
        ], static fn ($value) => $value !== null);

        $response = $this->client()->post("lists/{$listId}/contacts", $payload);

        if ($response->status() === 409 || $response->json('error.code') === 'MEMBER_EXISTS_WITH_EMAIL_ADDRESS') {
            $memberId = md5(mb_strtolower($localSubscriber->email));
            $response = $this->client()->put("lists/{$listId}/contacts/{$memberId}", $payload);
        }

        $response->throw();

        $contactId = (string) $response->json('id');

        if ($contactId === '') {
            throw new RuntimeException('EmailOctopus returned an invalid contact ID.');
        }

        return ['id' => $contactId, 'confirmed' => $response->json('status') === 'SUBSCRIBED'];
    }

    public function isConfirmed(string $contactId): bool
    {
        $listId = config('services.emailoctopus.list_id');
        try {
            $response = $this->client()->get("lists/{$listId}/contacts/".rawurlencode($contactId), [
                'api_key' => config('services.emailoctopus.api_key'),
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Unable to refresh newsletter status.');
        }

        if ($response->notFound()) {
            return false;
        }
        if (! $response->successful() || ! is_string($response->json('status'))) {
            throw new RuntimeException('Invalid newsletter status response.');
        }

        return $response->json('status') === 'SUBSCRIBED';
    }

    private function client(): PendingRequest
    {
        return \Illuminate\Support\Facades\Http::baseUrl(rtrim((string) config('services.emailoctopus.base_url'), '/').'/')
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('services.emailoctopus.timeout', 10))
            ->retry(2, 250, static fn ($error) => $error instanceof ConnectionException
                || ($error instanceof RequestException && $error->response->serverError()), throw: false);
    }
}
