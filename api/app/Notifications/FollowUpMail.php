<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use App\Services\FollowUps\Links;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;
use Symfony\Component\Mime\Email;

/**
 * Every follow-up email. Its words are in lang/{en,bn}/followups.php under the message's key, in the user's
 * language. It is written for $user, not for whoever receives it: in test mode it goes to the test address.
 */
class FollowUpMail extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    /**
     * @param  array<string, string>  $params  values for the text's placeholders; "url" is the button's link
     * @param  bool  $urgent  a service alert, sent even to someone who unsubscribed: it offers no unsubscribe link
     */
    public function __construct(
        public User $user,
        public string $key,
        public array $params = [],
        public bool $test = false,
        public bool $urgent = false,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $locale = $this->user->followUpLocale();
        $text = fn (string $part, array $with = []) => trans("followups.{$this->key}.{$part}", $with, $locale);
        // Names people typed (a container, a domain) go into Markdown lines: they must stay plain text.
        $safe = array_map(fn ($value) => TrackrMailMessage::literal((string) $value), Arr::except($this->params, 'url'));
        $first = trim(strtok($this->user->name, ' ') ?: '');
        $unsubscribe = $this->user->unsubscribeUrl();

        $mail = (new TrackrMailMessage)
            ->subject(($this->test ? "[Test for {$this->user->email}] " : '').$text('subject', $this->params))
            ->greeting($first !== ''
                ? trans('followups.greeting', ['name' => TrackrMailMessage::literal($first)], $locale)
                : trans('followups.greeting_plain', [], $locale));
        foreach ((array) $text('lines', $safe) as $line) {
            $mail->line($line);
        }
        $mail->action($text('action'), $this->params['url'] ?? Links::app());
        if (! $this->urgent) {
            $mail->line(trans('followups.unsubscribe', ['url' => $unsubscribe], $locale))
                // Lets Gmail and others show their own unsubscribe button; it POSTs to the same address.
                ->withSymfonyMessage(function (Email $message) use ($unsubscribe) {
                    $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribe}>");
                    $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                });
        }
        $mail->salutation(trans('followups.salutation', [], $locale))->reason($text('reason'));

        return config('mail.mailers.followups.host') ? $mail->mailer('followups') : $mail;
    }
}
