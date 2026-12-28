<?php

namespace App\Jobs;

use App\Models\Product;
use App\Services\ProductSubmissionReadiness;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ScheduleSubmissionReadiness implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public Product $product) {}

    public function handle(ProductSubmissionReadiness $readiness): void
    {
        $readiness->ensureReport($this->product);
    }
}
