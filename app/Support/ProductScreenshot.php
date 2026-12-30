<?php

namespace App\Support;

use App\Models\ProductMedia;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use RuntimeException;

final class ProductScreenshot
{
    private const WIDTHS = [480, 800, 1200, 1800];

    public const COVER_SIZES = '(max-width: 640px) calc(100vw - 32px), (max-width: 900px) calc(100vw - 48px), (max-width: 1200px) calc(100vw - 352px), 848px';

    public static function gallerySizes(?array $dimensions): string
    {
        // The gallery slides occupy 84% of the column, with object-fit: contain.
        [$width, $height] = $dimensions ?? [16, 9];
        $mobile = (int) ceil(180 * $width / $height);
        $desktop = (int) ceil(230 * $width / $height);

        return "(max-width: 640px) min(calc(84vw - 27px), {$mobile}px), (max-width: 900px) min(calc(84vw - 40px), {$desktop}px), min(calc(84vw - 296px), 713px, {$desktop}px)";
    }

    private static function directory(ProductMedia $media): string
    {
        return 'product_media/responsive/'.(int) $media->getKey();
    }

    /** @return array<int, string> */
    private static function paths(ProductMedia $media, ?array $dimensions): array
    {
        if (! $dimensions || ! $media->getKey() || ! in_array($media->type, ['image', 'screenshot'], true)) {
            return [];
        }

        $source = Storage::disk('public')->path($media->path);
        $version = substr(sha1($media->path.'|'.filemtime($source).'|'.filesize($source)), 0, 16);
        $paths = [];
        foreach (self::WIDTHS as $target) {
            $width = min($target, $dimensions[0]);
            $paths[$width] = self::directory($media)."/{$version}-{$width}.webp";
            if ($width === $dimensions[0]) {
                break;
            }
        }

        return $paths;
    }

    public static function sources(ProductMedia $media): array
    {
        $dimensions = PublicImageDimensions::forPath($media->path);
        $disk = Storage::disk('public');
        $candidates = [];
        foreach (self::paths($media, $dimensions) as $width => $path) {
            if ($disk->exists($path)) {
                $candidates[] = asset('storage/'.$path)." {$width}w";
            }
        }

        return [
            'src' => $media->medium_url ?: $media->url,
            'srcset' => implode(', ', $candidates),
            'dimensions' => $dimensions ?? PublicImageDimensions::forPath($media->path_medium),
        ];
    }

    public static function generate(ProductMedia $media, bool $force = false): bool
    {
        $dimensions = PublicImageDimensions::forPath($media->path);
        $paths = self::paths($media, $dimensions);
        if (! $paths) {
            return false;
        }

        $disk = Storage::disk('public');
        $source = $disk->path($media->path);
        $image = null;
        foreach (array_reverse($paths, true) as $width => $path) {
            if (! $force && $disk->exists($path)) {
                continue;
            }

            if (! $image) {
                $limit = ini_parse_quantity(ini_get('memory_limit'));
                $pixels = $dimensions[0] * $dimensions[1];
                $required = 6 * $pixels + 5 * $width * ceil($width * $dimensions[1] / $dimensions[0]) + 4194304;
                if (($limit > 0 && memory_get_usage(true) + $required > $limit) || getimagesize($source)[2] === IMAGETYPE_GIF) {
                    return false;
                }
                $image = ImageManager::gd()->read($source);
                if ($image->isAnimated() || $image->width() !== $dimensions[0]) {
                    return false;
                }
            }

            // Resample each size directly from the original without cloning its full pixel buffer.
            $height = max(1, (int) round($width * $image->height() / $image->width()));
            $preview = ImageManager::gd()->create($width, $height);
            $canvas = $preview->core()->native();
            imagealphablending($canvas, false);
            imagecopyresampled($canvas, $image->core()->native(), 0, 0, 0, 0, $width, $height, $image->width(), $image->height());
            $encoded = $preview->toWebp(quality: 83);
            unset($canvas, $preview);
            if (! $disk->put($path, (string) $encoded)) {
                throw new RuntimeException("Could not write {$path}");
            }
        }

        if ($image) {
            $obsolete = array_diff($disk->files(self::directory($media)), $paths);
            if ($obsolete) {
                $disk->delete(array_values($obsolete));
            }
        }

        return $image !== null;
    }

    public static function remove(ProductMedia $media): void
    {
        Storage::disk('public')->deleteDirectory(self::directory($media));
    }
}
