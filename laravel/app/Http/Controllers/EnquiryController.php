<?php

namespace App\Http\Controllers;

use App\Http\Requests\EnquiryRequest;
use App\Services\EnquiryIntake;
use App\Services\EnquiryMailer;

class EnquiryController extends Controller
{
    public function store(EnquiryRequest $request, EnquiryIntake $intake, EnquiryMailer $mailer)
    {
        $enquiry = $intake->accept($request);
        if ($enquiry?->wasRecentlyCreated) {
            // After the visitor has their answer. The scheduler retries whatever fails here.
            defer(fn () => $mailer->send($enquiry));
        }

        $done = [
            'title' => copy_text('form.ok_title'),
            'text' => copy_text('form.ok_text', [
                'method' => copy_text('form.methods.'.$request->validated('contact_method')),
                'ref' => $enquiry?->reference ?? 'RD-'.now()->format('ymd'),
            ]),
        ];

        return $request->expectsJson()
            ? response()->json($done, 201)
            : redirect()->to(lroute('contact').'#form')->with('enquiry_done', $done);
    }
}
