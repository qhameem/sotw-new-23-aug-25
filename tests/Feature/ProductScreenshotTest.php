<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\ProductScreenshot;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductScreenshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_cover_preload_matches_cover_and_gallery_remains_lazy(): void
    {
        $disk = Storage::fake('public');
        $product = Product::factory()->create();
        $disk->makeDirectory('products');
        foreach ([1920, 960] as $width) {
            $path = "products/{$width}.png";
            imagepng(imagecreatetruecolor($width, 100), $disk->path($path));
            $product->media()->create(['path' => $path, 'type' => 'screenshot', 'alt_text' => "Preview {$width}"]);
        }

        $dom = new DOMDocument;
        @$dom->loadHTML($this->get(route('products.show', $product))->assertOk()->getContent());
        $xpath = new DOMXPath($dom);
        $links = $xpath->query('//link[@rel="preload" and @imagesrcset]');
        $this->assertCount(1, $links);
        $cover = $xpath->query('//img[@alt="Preview 1920" and @loading="eager"]')->item(0);
        $this->assertSame('high', $cover->getAttribute('fetchpriority'));
        $this->assertSame($links[0]->getAttribute('imagesrcset'), $cover->getAttribute('srcset'));
        $this->assertSame($links[0]->getAttribute('imagesizes'), $cover->getAttribute('sizes'));
        $this->assertStringContainsString('1800w', $cover->getAttribute('srcset'));
        $second = $xpath->query('//img[@alt="Preview 960" and @loading="lazy"]')->item(0);
        $this->assertSame('async', $second->getAttribute('decoding'));
        $this->assertStringContainsString('960w', $second->getAttribute('srcset'));
        $this->assertStringNotContainsString('1200w', $second->getAttribute('srcset'));
        $this->assertNotSame($cover->getAttribute('sizes'), $second->getAttribute('sizes'));
        $this->assertCount(7, $disk->allFiles('product_media/responsive'));
        foreach ($disk->allFiles('product_media/responsive') as $path) {
            $size = getimagesize($disk->path($path));
            $this->assertSame('image/webp', $size['mime']);
            $this->assertStringEndsWith("-{$size[0]}.webp", $path);
        }
    }

    public function test_backfill_is_repeatable_and_preserves_fallbacks(): void
    {
        $disk = Storage::fake('public');
        $product = Product::factory()->create();
        $media = $product->media()->create(['path' => 'legacy.png', 'path_medium' => 'medium.png', 'type' => 'image', 'alt_text' => 'Legacy']);
        $this->assertSame('', ProductScreenshot::sources($media)['srcset']);
        $this->assertSame($media->medium_url, ProductScreenshot::sources($media)['src']);
        imagepng(imagecreatetruecolor(350, 200), $disk->path('legacy.png'));
        $this->artisan('product-media:responsive')->expectsOutputToContain('Generated for 1')->assertSuccessful();
        $this->artisan('product-media:responsive')->expectsOutputToContain('Generated for 0')->assertSuccessful();
        $this->assertStringEndsWith('350w', ProductScreenshot::sources($media)['srcset']);
        imagepng(imagecreatetruecolor(640, 200), $disk->path('legacy.png'));
        $media->save();
        $this->assertStringEndsWith('640w', ProductScreenshot::sources($media)['srcset']);
        $this->assertCount(2, $disk->allFiles('product_media/responsive'));
        $media->delete();
        $this->assertEmpty($disk->allFiles('product_media/responsive'));
        $disk->assertExists('legacy.png');
    }
}
