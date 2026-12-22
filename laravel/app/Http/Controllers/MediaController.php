<?php

namespace App\Http\Controllers;

use App\Services\Release;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    public function __invoke(string $path)
    {
        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);
        // This request means the link is missing, so make it for the next one.
        Release::linkMedia();

        return response()->file($disk->path($path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }
}
