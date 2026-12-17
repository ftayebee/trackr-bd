<?php

namespace Tests\Feature;

use App\Models\NotificationChannel;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Notifications\Concerns\RetriesMail;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A mail server that is down for a while must not lose customer email, and an admin must hear about it. */
class MailDeliveryTest extends TestCase
{
    private function routeToOps(string ...$events): void
    {
        $channel = NotificationChannel::create(['type' => 'webhook', 'name' => 'Ops', 'config' => ['url' => 'https://hooks.example.test/ops'], 'enabled' => true]);
        foreach ($events as $event) {
            DB::table('notification_routes')->insert(['channel_id' => $channel->id, 'event' => $event]);
        }
    }

    private function mailServerDown(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.scheme' => 'smtp',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => 1,
            'mail.mailers.smtp.timeout' => 2,
        ]);
        app('mail.manager')->purge('smtp');
    }

    public function test_customer_email_is_retried_for_hours_before_giving_up(): void
    {
        $job = new SendQueuedNotifications(collect([User::factory()->create()]), new VerifyEmailNotification, ['mail']);

        $this->assertGreaterThanOrEqual(8, $job->tries);
        $this->assertGreaterThanOrEqual(4 * 3600, array_sum($job->backoff()));
    }

    public function test_every_queued_notification_retries_mail(): void
    {
        foreach (glob(app_path('Notifications/*.php')) as $file) {
            $class = 'App\\Notifications\\'.basename($file, '.php');
            if (! is_subclass_of($class, ShouldQueue::class)) {
                continue;
            }
            $this->assertContains(RetriesMail::class, class_uses_recursive($class), "{$class} gives up on mail too soon");
        }
    }

    public function test_email_that_finally_fails_alerts_the_admins(): void
    {
        $this->routeToOps('mail.failed');
        $user = User::factory()->create(['email' => 'customer@example.test']);
        $this->mailServerDown();

        try {
            $user->notify(new VerifyEmailNotification);
        } catch (\Throwable) {
            // the sync queue rethrows after failing the job
        }

        $delivery = NotificationDelivery::where('event', 'mail.failed')->sole();
        $this->assertSame('customer@example.test', $delivery->payload['email']);
        $this->assertSame('VerifyEmailNotification', $delivery->payload['notification']);
    }

    public function test_unreachable_mail_server_alerts_once_until_it_recovers(): void
    {
        $this->routeToOps('mail.unreachable');
        $this->mailServerDown();

        $this->artisan('mail:check')->assertFailed();
        $this->artisan('mail:check')->assertFailed();
        $this->assertSame(1, NotificationDelivery::where('event', 'mail.unreachable')->count());

        config(['mail.default' => 'array']);
        $this->artisan('mail:check')->assertSuccessful();
        $this->assertFalse(Cache::has('mail.unreachable'));

        $this->mailServerDown();
        $this->artisan('mail:check')->assertFailed();
        $this->assertSame(2, NotificationDelivery::where('event', 'mail.unreachable')->count());
    }
}
