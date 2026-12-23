<?php

namespace App\Mail;

use App\Models\Product;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BadgeWarningMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Product $product,
        public bool $wasPublished = false,
        public ?string $failureMessage = null,
        public int $reminderDay = 0,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: match ($this->reminderDay) {
                Product::FINAL_BADGE_REMINDER => "Publication checks paused for {$this->product->name}",
                0 => "Badge verification failed for {$this->product->name}",
                default => "Day {$this->reminderDay} badge reminder for {$this->product->name}",
            },
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.badge-warning',
        );
    }
}
