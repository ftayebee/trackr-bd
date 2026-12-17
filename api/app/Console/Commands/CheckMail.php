<?php

namespace App\Console\Commands;

use App\Support\PlatformEvents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

/**
 * Logs in to the mail server the app sends through, as sending would. The first failure alerts the admins
 * (mail.unreachable); nothing more is sent until it works again, so a long outage is one alert, not hundreds.
 */
class CheckMail extends Command
{
    protected $signature = 'mail:check';

    protected $description = 'Check the app can reach and log in to its mail server; alert admins once when it cannot';

    public function handle(): int
    {
        $transport = Mail::mailer()->getSymfonyTransport();
        if (! $transport instanceof SmtpTransport) {
            Cache::forget('mail.unreachable');
            $this->info('Mail does not go through SMTP here; nothing to check.');

            return self::SUCCESS;
        }

        try {
            $transport->start();
            $transport->stop();
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 500);
            if (Cache::add('mail.unreachable', now()->toIso8601String(), now()->addDays(30))) {
                PlatformEvents::fire('mail.unreachable', ['summary' => (string) $transport, 'error' => $error]);
            }
            $this->error("Mail server unreachable: {$error}");

            return self::FAILURE;
        }

        Cache::forget('mail.unreachable');
        $this->info("Mail server reachable: {$transport}");

        return self::SUCCESS;
    }
}
