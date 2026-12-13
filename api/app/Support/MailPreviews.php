<?php

namespace App\Support;

use App\Notifications\Messages\TrackrMailMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;

/**
 * Every customer email with sample data, for design review: `php artisan mail:preview`
 * writes them to files, and /dev/mail serves them in local development.
 * Sample records are made inside a transaction that is rolled back, so nothing is kept.
 */
class MailPreviews
{
    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::builders());
    }

    public static function render(string $name): ?string
    {
        $build = self::builders()[$name] ?? null;
        if (! $build) {
            return null;
        }

        DB::beginTransaction();
        try {
            $mail = $build();

            return (string) ($mail instanceof MailMessage || $mail instanceof Mailable ? $mail->render() : $mail);
        } finally {
            DB::rollBack();
        }
    }

    /** @return array<string, \Closure(): (MailMessage|Mailable)> */
    private static function builders(): array
    {
        return [
            'layout-sample' => fn () => (new TrackrMailMessage)
                ->subject('Layout sample')
                ->greeting('Hi Ada,')
                ->line('This is what every Trackr email looks like: a short opening line, one clear button, and the details after it.')
                ->action('Open Trackr', rtrim(config('platform.frontend_url'), '/').'/app')
                ->line('A closing line with anything the reader should know.')
                ->reason('You are seeing this because you opened an email preview.'),
        ];
    }
}
