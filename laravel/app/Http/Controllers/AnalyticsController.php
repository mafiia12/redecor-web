<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Counts page views and a few actions per day. No cookie, IP address or visitor id is stored. */
class AnalyticsController extends Controller
{
    private const EVENTS = ['pageview', 'whatsapp', 'phone', 'email', 'profile', 'enquiry'];

    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'in:'.implode(',', self::EVENTS)],
            'path' => ['required', 'string', 'max:190', 'regex:#^/[A-Za-z0-9/_\-]*$#'],
            'lang' => ['required', 'in:en,ar'],
        ]);
        if (auth()->guest() && ! preg_match('/bot|crawl|spider|slurp|preview/i', (string) $request->userAgent())) {
            DB::table('analytics_daily')->upsert(
                [['day' => today()->toDateString(), 'count' => 1] + $data],
                ['day', 'name', 'path', 'lang'],
                ['count' => DB::raw('count + 1')],
            );
        }

        return response()->noContent();
    }
}
