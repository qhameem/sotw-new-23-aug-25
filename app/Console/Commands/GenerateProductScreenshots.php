<?php

namespace App\Console\Commands;

use App\Models\ProductMedia;
use App\Support\ProductScreenshot;
use Illuminate\Console\Command;
use Throwable;

class GenerateProductScreenshots extends Command
{
    protected $signature = 'product-media:responsive {--force : Rebuild existing variants}';

    protected $description = 'Generate responsive WebP previews for local product images';

    public function handle(): int
    {
        $generated = $skipped = $failed = 0;
        $items = ProductMedia::whereIn('type', ['image', 'screenshot'])->lazyById(100);

        foreach ($items as $media) {
            try {
                if (ProductScreenshot::generate($media, $this->option('force'))) {
                    $generated++;
                } else {
                    $skipped++;
                }
            } catch (Throwable $e) {
                $failed++;
                $this->error("Media {$media->id}: {$e->getMessage()}");
            }
        }

        $this->info("Generated for {$generated} images, skipped {$skipped}, failed {$failed}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
