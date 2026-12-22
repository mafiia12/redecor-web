<?php

namespace App\Http\Controllers;

use App\Models\SiteDocument;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function __invoke(string $slot)
    {
        $doc = SiteDocument::public($slot);
        abort_unless($doc && Storage::disk('local')->exists($doc->storagePath()), 404);

        return Storage::disk('local')->download($doc->storagePath(), $doc->filename, ['Content-Type' => 'application/pdf']);
    }
}
