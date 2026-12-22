<?php

namespace App\Services;

use App\Mail\EnquiryDigest;
use App\Mail\NewEnquiry;
use App\Models\Enquiry;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EnquiryMailer
{
    public const MAX_ATTEMPTS = 5;

    public function configured(): bool
    {
        return config('redecor.notify_to') !== [] && config('mail.default') !== 'log' && (config('mail.default') !== 'smtp' || filled(config('mail.mailers.smtp.host')));
    }

    public function send(Enquiry $enquiry): bool
    {
        if (! $this->configured()) {
            $enquiry->update(['notify_status' => 'not_configured']);

            return false;
        }
        try {
            Mail::to(config('redecor.notify_to'))->send(new NewEnquiry($enquiry));
            $enquiry->update(['notify_status' => 'sent', 'notified_at' => now(), 'notify_attempts' => $enquiry->notify_attempts + 1, 'notify_error' => '']);

            return true;
        } catch (Throwable $e) {
            report($e);
            // The server's answer can contain the user name, so only its type is shown in the panel.
            $enquiry->update(['notify_status' => 'failed', 'notify_attempts' => $enquiry->notify_attempts + 1, 'notify_error' => class_basename($e)]);
            if ($enquiry->notify_attempts >= self::MAX_ATTEMPTS) {
                OpsAlert::send('notification-failed', "Enquiry {$enquiry->reference} could not be e-mailed. Check the SMTP settings.");
            }

            return false;
        }
    }

    /** Called every few minutes by the scheduler. Waits longer after each failure. */
    public function retryPending(): int
    {
        if (! $this->configured()) {
            return 0;
        }
        $sent = 0;
        Enquiry::whereIn('notify_status', ['pending', 'failed', 'not_configured'])->where('notify_attempts', '<', self::MAX_ATTEMPTS)
            ->where('created_at', '>', now()->subDays(7))->orderBy('id')->limit(20)->get()
            ->filter(fn (Enquiry $e) => $e->notify_attempts === 0 ? $e->created_at->lt(now()->subMinute()) : $e->updated_at->lt(now()->subMinutes(5 * 2 ** $e->notify_attempts)))
            ->each(function (Enquiry $e) use (&$sent) {
                $sent += (int) $this->send($e);
            });

        return $sent;
    }

    public function digest(): bool
    {
        $to = config('redecor.digest_to');
        if ($to === [] || ! $this->configured()) {
            return false;
        }
        $new = Enquiry::where('created_at', '>', now()->subDay())->where('status', '!=', 'spam')->orderByDesc('id')->get();
        $overdue = Enquiry::overdue()->with('assignee')->orderBy('next_follow_up')->get();
        if ($new->isEmpty() && $overdue->isEmpty()) {
            return false;
        }
        Mail::to($to)->send(new EnquiryDigest($new, $overdue));

        return true;
    }
}
