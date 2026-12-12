<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent from Admin → Settings to prove the email delivery settings work. */
class TestEmail extends Mailable
{
    use Queueable;

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Trackr test email');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>This is a test email from Trackr. Email delivery is working.</p>');
    }
}
