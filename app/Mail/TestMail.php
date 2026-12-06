<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $applicationName) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Test email from '.$this->applicationName,
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: '<p>This is a test email from <strong>'.e($this->applicationName).'</strong>.</p>'
                .'<p>If you received it, the configured SMTP account is working.</p>',
        );
    }
}
