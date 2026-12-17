<?php

namespace Phpguard\Laracheck\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Phpguard\Laracheck\Support\I18n;

class DigestMail extends Mailable
{
    public function __construct(public array $digest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[laracheck] '.I18n::t(':app: the last :days days', ['app' => config('app.name'), 'days' => $this->digest['days']]));
    }

    public function content(): Content
    {
        return new Content(view: 'laracheck::mail.digest', with: ['d' => $this->digest]);
    }
}
