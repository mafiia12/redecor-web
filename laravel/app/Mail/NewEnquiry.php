<?php

namespace App\Mail;

use App\Models\Enquiry;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class NewEnquiry extends Mailable
{
    public function __construct(public Enquiry $enquiry) {}

    public function envelope(): Envelope
    {
        $e = $this->enquiry;

        return new Envelope(
            subject: "طلب جديد {$e->reference}: ".__("site.form.services.{$e->service}", [], 'ar').' - '.str_replace(["\r", "\n"], ' ', $e->name),
            replyTo: $e->email !== '' ? [new Address($e->email, $e->name)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.new-enquiry', text: 'mail.new-enquiry-text');
    }
}
