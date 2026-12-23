<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

class EnquiryDigest extends Mailable
{
    public function __construct(public Collection $new, public Collection $overdue) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "ملخص الطلبات: {$this->new->count()} جديد، {$this->overdue->count()} متابعة متأخرة");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.digest');
    }
}
