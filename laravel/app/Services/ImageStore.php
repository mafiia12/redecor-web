<?php

namespace App\Services;

use App\Models\Image;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Turns an uploaded photo into responsive WebP files. The original and its EXIF data are not kept. */
class ImageStore
{
    private const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function fromUpload(UploadedFile $file): Image
    {
        return $this->fromPath($file->getRealPath(), $file->getClientOriginalName());
    }

    public function fromPath(string $path, string $originalName = ''): Image
    {
        $sha = hash_file('sha256', $path);
        $image = Image::where('sha256', $sha)->first();
        if ($image && collect($image->widths)->every(fn ($w) => Storage::disk('public')->exists($image->path($w)))) {
            return $image;
        }

        $gd = $this->read($path);
        $width = imagesx($gd);
        $height = imagesy($gd);
        $key = $image->key ?? bin2hex(random_bytes(16));

        $widths = [];
        foreach ($this->targetWidths($width) as $w) {
            $copy = $w === $width ? $gd : imagescale($gd, $w, max(1, (int) round($height * $w / $width)), IMG_BICUBIC);
            imagesavealpha($copy, true);
            ob_start();
            imagewebp($copy, null, config('redecor.image.quality'));
            if (! Storage::disk('public')->put("{$key}/{$w}.webp", ob_get_clean())) {
                throw new RuntimeException(__('admin.image_disk'));
            }
            $widths[] = $w;
        }
        $facts = ['width' => $width, 'height' => $height, 'widths' => $widths, 'format' => 'webp', 'color' => $this->averageColor($gd)];
        if ($image) {
            return tap($image)->update($facts);
        }

        return Image::create($facts + ['key' => $key, 'sha256' => $sha, 'original_name' => mb_substr($originalName ?: basename($path), 0, 255)]);
    }

    /** @return string[] codes for what is weak about this photo (texts under admin.quality in the language files) */
    public function qualityWarnings(int $width, int $height, bool $cover = false): array
    {
        $rules = config('redecor.image');
        $aspect = $height ? $width / $height : 0;

        return array_values(array_filter([
            $width < $rules['min_gallery_width'] ? 'small' : null,
            $cover && $width < $rules['min_cover_width'] ? 'small_cover' : null,
            $aspect < $rules['min_aspect'] || $aspect > $rules['max_aspect'] ? 'aspect' : null,
        ]));
    }

    private function targetWidths(int $width): array
    {
        $widths = array_values(array_filter(config('redecor.image.widths'), fn ($w) => $w <= $width));
        $largest = end($widths) ?: 0;
        $limit = max(config('redecor.image.widths'));
        if ($largest < $width && ($largest === 0 || min($width, $limit) > $largest * 1.12)) {
            $widths[] = min($width, $limit);
        }

        return $widths;
    }

    private function read(string $path): \GdImage
    {
        $info = @getimagesize($path);
        if (! $info || ! in_array($info['mime'], self::TYPES, true)) {
            throw new RuntimeException(__('admin.image_type'));
        }
        [$w, $h] = $info;
        if ($w * $h > 80_000_000) {
            throw new RuntimeException(__('admin.image_too_big'));
        }
        // GD needs about 5 bytes a pixel, twice while resizing.
        $this->raiseMemory((int) ($w * $h * 5 * 2.2) + 64 * 1024 * 1024);

        $gd = match ($info['mime']) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
        };
        if (! $gd) {
            throw new RuntimeException(__('admin.image_broken'));
        }
        imagepalettetotruecolor($gd);
        imagealphablending($gd, false);
        if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($path)['Orientation'] ?? 1)] ?? 0;
            $gd = $turn ? imagerotate($gd, $turn, 0) : $gd;
        }

        return $gd;
    }

    private function raiseMemory(int $needed): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit > 0 && $limit < $needed + memory_get_usage()) {
            @ini_set('memory_limit', (string) min($needed + memory_get_usage(), 1024 * 1024 * 1024));
        }
    }

    private function averageColor(\GdImage $gd): string
    {
        $dot = imagescale($gd, 1, 1, IMG_BICUBIC);
        $c = imagecolorsforindex($dot, imagecolorat($dot, 0, 0));

        return $c['alpha'] > 60 ? '#FFFFFF' : sprintf('#%02X%02X%02X', $c['red'], $c['green'], $c['blue']);
    }
}
