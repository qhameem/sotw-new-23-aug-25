<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SearchLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'search_term',
        'result_count',
        'source',
        'ip_address',
        'country_code',
        'country_name',
        'city',
        'user_agent',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $log) {
            if ($log->isDirty('search_term') || $log->isDirty('user_agent')) {
                $log->seo_term = \App\Services\Seo\SearchTerm::normalize($log->search_term, $log->user_agent);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
