<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use App\Services\FollowUps\Links;
use App\Services\FollowUps\Texts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Email;
use Throwable;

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
     * @param  int|null  $sendId  the followup_sends row this email was claimed with
     */
    public function __construct(
        public User $user,
        public string $key,
        public array $params = [],
        public bool $test = false,
        public bool $urgent = false,
        public ?int $sendId = null,
    ) {}

    /**
     * Every retry failed: give the send-log row back, so the next hourly run sends this message again while it
     * is still due. Called by the queue.
     */
    public function failed(?Throwable $exception = null): void
    {
        if ($this->sendId !== null) {
            DB::table('followup_sends')->where('id', $this->sendId)->delete();
        }
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        $locale = $this->user->followUpLocale();
        $text = fn (string $part, array $with = []) => Texts::line($this->key, $part, $locale, $with);
        $shared = fn (string $part, array $with = []) => Texts::line(Texts::SHARED, $part, $locale, $with);
        $values = array_map(strval(...), Arr::except($this->params, 'url'));
        // Names people typed (a container, a domain) go into Markdown lines: they must stay plain text.
        $safe = array_map(TrackrMailMessage::literal(...), $values);
        $first = trim(strtok($this->user->name, ' ') ?: '');
        // A test copy shows the line but must not be able to unsubscribe the real customer.
        $unsubscribe = $this->test ? rtrim((string) config('platform.frontend_url'), '/').'/unsubscribe' : $this->user->unsubscribeUrl();

        $mail = (new TrackrMailMessage)
            ->subject(($this->test ? "[Test for {$this->user->email}] " : '').$text('subject', $values))
            ->greeting($first !== '' ? $shared('greeting', ['name' => TrackrMailMessage::literal($first)]) : $shared('greeting_plain'));
        foreach (Texts::lines($this->key, $locale, $safe) as $line) {
            $mail->line($line);
        }
        $mail->action($text('action'), $this->params['url'] ?? Links::app());
        if (! $this->urgent) {
            $mail->line($shared('unsubscribe', ['url' => $unsubscribe]));
        }
        if (! $this->urgent && ! $this->test) {
            // Lets Gmail and others show their own unsubscribe button; it POSTs to the same address.
            $mail->withSymfonyMessage(function (Email $message) use ($unsubscribe) {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribe}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
        }
        $mail->salutation($shared('salutation'))->reason($text('reason'));

        return config('mail.mailers.followups.host') ? $mail->mailer('followups') : $mail;
    }
}
