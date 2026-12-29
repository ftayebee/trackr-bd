<?php

namespace App\Notifications;

use App\Notifications\Concerns\RetriesMail;
use App\Notifications\Messages\TrackrMailMessage;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * The link opens the Nuxt /verify-email page, which calls Fortify's verify route with the same
 * id, hash and signature. The signature is relative (path and query only), so it still matches
 * when the API sits behind a TLS-terminating proxy.
 */
class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable, RetriesMail;

    /** How long the emailed link works, as set in Admin → Settings → Sign-up (3 days unless changed). */
    public static function hours(): int
    {
        return (int) Settings::get('signup.verify_link_hours');
    }

    /** That time in words: whole days when it is a number of days, hours otherwise. */
    public static function lifetime(): string
    {
        $hours = self::hours();
        [$count, $unit] = $hours % 24 === 0 ? [intdiv($hours, 24), 'day'] : [$hours, 'hour'];

        return $count === 1 ? "1 {$unit}" : "{$count} {$unit}s";
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): TrackrMailMessage
    {
        return (new TrackrMailMessage)->greetingFor($notifiable)
            ->subject('Verify your email address')
            ->line('Confirm this is your email address to finish setting up your Trackr account.')
            ->action('Verify email address', $this->url($notifiable))
            ->line('The link works for '.self::lifetime().'.')
            ->reason("You're receiving this because this address was used to sign up for Trackr. If that wasn't you, ignore this email.");
    }

    public function url(object $notifiable): string
    {
        $signed = URL::temporarySignedRoute('verification.verify', now()->addHours(self::hours()), [
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
        ], absolute: false);
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        return rtrim(config('platform.frontend_url'), '/').'/verify-email?'.http_build_query([
            'id' => $notifiable->getKey(),
            'hash' => sha1($notifiable->getEmailForVerification()),
            'expires' => $query['expires'],
            'signature' => $query['signature'],
        ]);
    }
}
