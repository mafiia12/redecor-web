<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Services\ImageStore;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ImagesTest extends TestCase
{
    public function test_a_photo_becomes_several_webp_sizes_and_loses_its_camera_data(): void
    {
        $jpeg = $this->jpeg(2600, 1700);
        // A camera block with a location, as phones write it.
        $exif = "Exif\0\0II*\0".str_repeat('GPS 30.05,31.23 ', 8);
        file_put_contents($jpeg, substr(file_get_contents($jpeg), 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr(file_get_contents($jpeg), 2));
        $image = app(ImageStore::class)->fromPath($jpeg, 'IMG_2231.jpg');

        $this->assertSame([480, 960, 1600, 2400], $image->widths);
        foreach ($image->widths as $w) {
            $bytes = Storage::disk('public')->get($image->path($w));
            $this->assertSame([$w, 'image/webp'], [getimagesizefromstring($bytes)[0], getimagesizefromstring($bytes)['mime']]);
            $this->assertStringNotContainsString('GPS', $bytes);
        }
        $this->assertSame($image->id, app(ImageStore::class)->fromPath($jpeg)->id, 'the same file is stored once');
    }

    public function test_something_that_is_not_a_photo_is_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'rd');
        file_put_contents($path, 'GIF89a<?php echo 1;');
        $this->expectException(RuntimeException::class);
        app(ImageStore::class)->fromPath($path, 'x.jpg');
    }

    public function test_photos_are_served_with_long_caching_when_the_host_has_no_symlink(): void
    {
        $image = $this->image();
        $r = $this->get($image->url(480))->assertOk();
        $this->assertSame('image/webp', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('immutable', $r->headers->get('Cache-Control'));
        $this->assertNull($r->headers->getCookies()[0] ?? null);
        $this->get('/media/../.env')->assertNotFound();
        $this->get('/media/'.$image->key.'/999.webp')->assertNotFound();
        $image->delete();
        $this->assertSame([], Storage::disk('public')->allFiles($image->key));
        $this->assertSame(0, Image::count());
    }
}
