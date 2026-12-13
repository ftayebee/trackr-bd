<?php

namespace App\Mail;

use App\Support\PlatformEvents;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PlatformEventMail extends Mailable
{
    public function __construct(public string $event, public array $payload, public CarbonInterface $occurredAt) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Trackr] '.PlatformEvents::summary($this->event, $this->payload));
    }

    public function content(): Content
    {
        // Values land in a Markdown table: flatten structures and keep pipes from splitting cells.
        $rows = collect($this->payload)->map(fn ($v) => str_replace('|', '/', is_scalar($v) || $v === null ? (string) $v : json_encode($v)))->all();

        return new Content(markdown: 'mail.platform-event', with: [
            'summary' => PlatformEvents::summary($this->event, $this->payload),
            'rows' => $rows,
        ]);
    }
}
