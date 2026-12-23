<?php

namespace App\Http\Controllers;

use App\Models\PreviewLink;
use App\Support\Visibility;
use Illuminate\Http\Request;

class PreviewController extends Controller
{
    public function enter(Request $request, string $token)
    {
        $link = PreviewLink::findUsable($token);
        abort_unless($link !== null, 403);
        $link->updateQuietly(['last_used_at' => now()]);
        $request->session()->regenerate();
        $request->session()->put(Visibility::SESSION_KEY, $link->id);

        return redirect()->route('en.home');
    }

    public function exit(Request $request)
    {
        $request->session()->forget([Visibility::SESSION_KEY, 'staff_preview']);

        return redirect()->route('en.home');
    }
}
