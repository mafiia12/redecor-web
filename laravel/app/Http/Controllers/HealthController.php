<?php

namespace App\Http\Controllers;

use App\Models\Enquiry;
use App\Services\Backup;
use App\Services\EnquiryMailer;
use App\Services\Readiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** For an uptime monitor: 200 or 503. The details need the X-Health-Token header (HEALTH_TOKEN in .env). */
class HealthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $checks = [
            'database' => $this->works(function () use (&$failed) {
                $failed = Enquiry::whereIn('notify_status', ['failed', 'not_configured'])->count();

                return true;
            }),
            'storage' => $this->works(function () {
                $disk = Storage::disk('local');
                $name = 'health-'.bin2hex(random_bytes(4));

                return $disk->put($name, 'ok') && $disk->delete($name);
            }),
        ];
        $ok = ! in_array(false, $checks, true);
        $token = (string) config('redecor.health_token');
        if ($token !== '' && hash_equals($token, (string) $request->header('X-Health-Token'))) {
            $latest = Backup::all()[0]['time'] ?? null;
            $checks += [
                'cron' => $checks['database'] && Readiness::system()['cron']['ok'], 'mail_configured' => app(EnquiryMailer::class)->configured(),
                'failed_notifications' => $failed ?? null, 'last_backup_hours' => $latest ? round((time() - $latest) / 3600, 1) : null,
            ];

            return response()->json(['ok' => $ok] + $checks, $ok ? 200 : 503);
        }

        return response()->json(['ok' => $ok], $ok ? 200 : 503);
    }

    private function works(callable $check): bool
    {
        try {
            return (bool) $check();
        } catch (Throwable) {
            return false;
        }
    }
}
