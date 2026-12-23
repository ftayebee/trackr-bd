<?php

namespace Tests\Feature\Admin;

use App\Jobs\DeliverPlatformEvent;
use App\Mail\PlatformEventMail;
use App\Models\NotificationChannel;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Support\PlatformEvents;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class NotificationChannelsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->platformAdmin());
    }

    private function webhook(string $url = 'https://hooks.example.test/trackr'): array
    {
        return $this->postJson('/api/v1/admin/notifications/channels', ['type' => 'webhook', 'name' => 'Ops hook', 'config' => ['url' => $url]])
            ->assertCreated()->json();
    }

    private function route(NotificationChannel|int $channel, array $events): void
    {
        $id = $channel instanceof NotificationChannel ? $channel->id : $channel;
        $this->putJson('/api/v1/admin/notifications/routes', ['routes' => array_fill_keys($events, [$id])])->assertOk();
    }

    public function test_fire_queues_only_routed_enabled_channels(): void
    {
        Queue::fake();
        $a = $this->webhook()['data']['id'];
        $b = $this->webhook('https://hooks.example.test/b')['data']['id'];
        $this->putJson('/api/v1/admin/notifications/routes', ['routes' => ['container.error' => [$a, $b]]])->assertOk();
        NotificationChannel::find($b)->update(['enabled' => false]);

        PlatformEvents::fire('container.error', ['container' => 'abc']);
        PlatformEvents::fire('customer.signed_up', ['email' => 'x@example.com']);

        Queue::assertPushedOn('notify', DeliverPlatformEvent::class);
        Queue::assertPushed(DeliverPlatformEvent::class, 1);
        $this->assertSame(1, NotificationDelivery::where('channel_id', $a)->where('event', 'container.error')->count());
    }

    public function test_unknown_event_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PlatformEvents::fire('nope.event', []);
    }

    public function test_webhook_signature_header_matches_hmac(): void
    {
        Http::fake(['hooks.example.test/*' => Http::response('ok', 200)]);
        $created = $this->webhook();
        $secret = $created['signing_secret'];
        $this->route($created['data']['id'], ['container.error']);

        PlatformEvents::fire('container.error', ['container' => 'abc']);

        Http::assertSent(function (Request $request) use ($secret) {
            $ts = $request->header('X-Trackr-Timestamp')[0];
            $expected = 'sha256='.hash_hmac('sha256', $ts.'.'.$request->body(), $secret);

            return $request->header('X-Trackr-Signature')[0] === $expected
                && $request->header('X-Trackr-Event')[0] === 'container.error'
                && $request['event'] === 'container.error'
                && $request['data']['container'] === 'abc';
        });
        $this->assertSame('sent', NotificationDelivery::sole()->status);
    }

    public function test_slack_url_and_webhook_secret_never_returned(): void
    {
        $created = $this->webhook();
        $slack = $this->postJson('/api/v1/admin/notifications/channels', [
            'type' => 'slack', 'name' => 'Ops Slack', 'config' => ['url' => 'https://hooks.slack.com/services/T000/B000/SECRETPART1234'],
        ])->assertCreated();
        $this->assertStringNotContainsString('SECRETPART', $slack->getContent());

        $list = $this->getJson('/api/v1/admin/notifications')->assertOk();
        $this->assertStringNotContainsString('SECRETPART', $list->getContent());
        $this->assertStringNotContainsString($created['signing_secret'], $list->getContent());
        $list->assertJsonPath('channels.1.config.url', ['set' => true, 'hint' => '1234'])
            ->assertJsonPath('channels.0.config.secret.set', true)
            ->assertJsonPath('channels.0.config.url', 'https://hooks.example.test/trackr');
        $this->assertCount(count(PlatformEvents::EVENTS), $list->json('events'));
    }

    public function test_webhook_secret_returned_once_on_create(): void
    {
        $created = $this->webhook();

        $this->assertSame(40, strlen($created['signing_secret']));
        $this->assertSame($created['signing_secret'], NotificationChannel::find($created['data']['id'])->config['secret']);
        $this->getJson('/api/v1/admin/notifications')->assertJsonMissingPath('signing_secret');
    }

    public function test_email_channel_gets_every_event_by_default(): void
    {
        $id = $this->postJson('/api/v1/admin/notifications/channels', [
            'type' => 'email', 'name' => 'Ops inbox', 'config' => ['recipients' => ['ops@trackr.test']],
        ])->assertCreated()->json('data.id');

        $routes = $this->getJson('/api/v1/admin/notifications')->assertOk()->json('routes');
        $this->assertSame([$id], $routes['usage.blocked']);
        $this->assertSame([$id], $routes['customer.signed_up']);
    }

    public function test_failed_delivery_recorded_with_status_code(): void
    {
        Http::fake(['hooks.example.test/*' => Http::response('nope', 500)]);
        Queue::fake();
        $this->route($this->webhook()['data']['id'], ['container.error']);
        PlatformEvents::fire('container.error', ['container' => 'abc']);
        $delivery = NotificationDelivery::sole();

        try {
            (new DeliverPlatformEvent($delivery->id))->handle();
            $this->fail('A failed delivery must throw so the queue retries it.');
        } catch (\RuntimeException) {
        }

        $delivery->refresh();
        $this->assertSame('failed', $delivery->status);
        $this->assertSame(500, $delivery->response_code);
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame([10, 60, 300], (new DeliverPlatformEvent($delivery->id))->backoff);
        $this->assertSame(4, (new DeliverPlatformEvent($delivery->id))->tries);
    }

    public function test_test_button_sends_sample(): void
    {
        Mail::fake();
        $id = $this->postJson('/api/v1/admin/notifications/channels', [
            'type' => 'email', 'name' => 'Ops inbox', 'config' => ['recipients' => ['ops@trackr.test']],
        ])->json('data.id');

        $this->postJson("/api/v1/admin/notifications/channels/{$id}/test")->assertOk()
            ->assertJsonPath('data.status', 'sent')->assertJsonPath('data.event', 'test');

        Mail::assertSent(PlatformEventMail::class, fn ($m) => $m->hasTo('ops@trackr.test') && $m->event === 'test');
    }

    public function test_an_email_channel_can_send_to_every_platform_admin_looked_up_at_send_time(): void
    {
        Mail::fake();
        $this->postJson('/api/v1/admin/notifications/channels', ['type' => 'email', 'name' => 'Nobody', 'config' => ['recipients' => []]])
            ->assertUnprocessable()->assertJsonValidationErrors('config.recipients');
        $id = $this->postJson('/api/v1/admin/notifications/channels', [
            'type' => 'email', 'name' => 'Admins', 'config' => ['all_admins' => true],
        ])->assertCreated()->assertJsonPath('data.config.all_admins', true)->json('data.id');

        // Added after the channel: still gets the alert.
        $later = User::factory()->create(['email' => 'second-admin@trackr.test', 'is_admin' => true]);
        $customer = User::factory()->create(['email' => 'customer@shop.test']);

        $this->postJson("/api/v1/admin/notifications/channels/{$id}/test")->assertOk()->assertJsonPath('data.status', 'sent');

        Mail::assertSent(PlatformEventMail::class, fn ($m) => $m->hasTo(auth()->user()->email) && $m->hasTo($later->email) && ! $m->hasTo($customer->email));
    }

    public function test_resend_requeues(): void
    {
        Queue::fake();
        $this->route($this->webhook()['data']['id'], ['container.error']);
        PlatformEvents::fire('container.error', []);
        $delivery = NotificationDelivery::sole();
        $delivery->update(['status' => 'failed', 'attempts' => 4]);

        $this->postJson("/api/v1/admin/notifications/deliveries/{$delivery->id}/resend")->assertOk();

        Queue::assertPushed(DeliverPlatformEvent::class, 2);
        $this->assertSame('pending', $delivery->fresh()->status);
    }

    public function test_signup_fires_customer_signed_up(): void
    {
        Queue::fake();
        $this->route($this->webhook()['data']['id'], ['customer.signed_up']);
        auth()->guard('web')->logout();

        $this->postJson('/auth/register', [
            'name' => 'New Person', 'email' => 'new@example.com',
            'password' => 'secret-password-1', 'password_confirmation' => 'secret-password-1',
        ])->assertCreated();

        $delivery = NotificationDelivery::sole();
        $this->assertSame('customer.signed_up', $delivery->event);
        $this->assertSame('new@example.com', $delivery->payload['email']);
    }

    public function test_prune_deletes_older_than_30_days(): void
    {
        Queue::fake();
        $this->route($this->webhook()['data']['id'], ['container.error']);
        PlatformEvents::fire('container.error', []);
        PlatformEvents::fire('container.error', []);
        NotificationDelivery::first()->forceFill(['created_at' => now()->subDays(31)])->save();

        $this->artisan('notifications:prune')->assertSuccessful();

        $this->assertSame(1, NotificationDelivery::count());
    }

    public function test_deliveries_list_filters(): void
    {
        Queue::fake();
        $id = $this->webhook()['data']['id'];
        $this->route($id, ['container.error']);
        PlatformEvents::fire('container.error', []);

        $this->getJson("/api/v1/admin/notifications/deliveries?channel={$id}&status=pending")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/notifications/deliveries?status=sent')->assertOk()->assertJsonCount(0, 'data');
    }
}
