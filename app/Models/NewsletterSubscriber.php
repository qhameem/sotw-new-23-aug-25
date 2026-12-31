<?php

namespace App\Models;

use App\Jobs\RefreshNewsletterStatus;
use Illuminate\Database\Eloquent\Model;

class NewsletterSubscriber extends Model
{
    protected $fillable = [
        'email',
        'first_name',
        'status',
        'source',
        'consented_at',
        'synced_at',
        'provider_contact_id',
        'last_error',
    ];

    public static function confirmedForRequest(): bool
    {
        $email = auth()->user()?->email;
        $id = session('newsletter_subscriber_id');

        if (! $email && ! $id) {
            return false;
        }

        $subscriber = $email
            ? static::where('email', mb_strtolower($email))->first()
            : static::find($id);

        if ($subscriber?->provider_contact_id && $subscriber->synced_at?->lt(now()->subHour())
            && config('services.emailoctopus.api_key') && config('services.emailoctopus.list_id')) {
            RefreshNewsletterStatus::dispatch($subscriber->id);
        }

        return $subscriber?->status === 'confirmed';
    }

    protected function casts(): array
    {
        return [
            'consented_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }
}
