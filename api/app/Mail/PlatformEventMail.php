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
        $rows = collect($this->payload)->map(fn ($v, $k) => '<tr><td style="padding:2px 12px 2px 0;color:#666">'.e($k).'</td><td>'
            .e(is_scalar($v) || $v === null ? (string) $v : json_encode($v)).'</td></tr>')->implode('');

        return new Content(htmlString: '<p><strong>'.e(PlatformEvents::summary($this->event, $this->payload)).'</strong></p>'
            .'<p style="color:#666">'.e($this->event).' · '.e($this->occurredAt->toDayDateTimeString()).' UTC</p>'
            .($rows ? '<table>'.$rows.'</table>' : ''));
    }
}
