<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsletterIssue extends Model
{
    protected $fillable = ['week', 'candidates', 'content', 'revision', 'approved_by', 'approved_at', 'campaign_id', 'sent_at', 'synced_at', 'report'];

    protected $casts = [
        'week' => 'immutable_date', 'content' => 'array', 'candidates' => 'array', 'report' => 'array',
        'approved_at' => 'datetime', 'sent_at' => 'datetime', 'synced_at' => 'datetime',
    ];

    public function setWeekAttribute(string $week): void
    {
        $this->attributes['week'] = $this->asDateTime($week)->toDateString();
    }

    public function status(): string
    {
        return $this->sent_at ? 'Sent' : ($this->approved_at ? 'Approved' : 'Draft');
    }

    public function campaignName(): string
    {
        return 'SOTW Weekly '.$this->week->format('o-W');
    }

    public function html(string $mode = 'preview'): string
    {
        return view('newsletter.issue', ['issue' => $this, 'mode' => $mode])->render();
    }
}
