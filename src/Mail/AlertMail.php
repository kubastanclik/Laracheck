<?php

namespace Phpguard\Laracheck\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AlertMail extends Mailable
{
    public function __construct(public string $subjectLine, public string $body, public ?string $link = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[laracheck] '.$this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'laracheck::mail.alert');
    }
}
