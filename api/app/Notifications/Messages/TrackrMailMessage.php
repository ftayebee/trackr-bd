<?php

namespace App\Notifications\Messages;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Every customer email is built with this: Laravel's mail message plus the one line that
 * tells the reader why they got it, shown above the footer of the Trackr layout.
 */
class TrackrMailMessage extends MailMessage
{
    public function reason(string $why): static
    {
        $this->viewData['reason'] = $why;

        return $this;
    }
}
