<?php

namespace Tests\Feature\FollowUps;

use App\Services\Sms\LogSmsSender;
use App\Services\Sms\SmsFailed;
use App\Services\Sms\SmsFlowSender;
use App\Services\Sms\SmsSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsSenderTest extends TestCase
{
    public function test_it_posts_the_message_with_the_key_and_idempotency_header(): void
    {
        config(['services.smsflow.key' => 'sk_test']);
        Http::fake(['smsflow.bd/*' => Http::response(['ok' => true])]);

        $sender = app(SmsSender::class);
        $this->assertInstanceOf(SmsFlowSender::class, $sender);
        $sender->send('+8801712345678', 'Hi', 'k-1');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://smsflow.bd/api/v1/sms/send'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer sk_test')
            && $request->hasHeader('Idempotency-Key', 'k-1')
            && $request->data() === ['to' => '+8801712345678', 'message' => 'Hi', 'type' => 'transactional']);
    }

    public function test_an_error_answer_throws(): void
    {
        config(['services.smsflow.key' => 'sk_test']);
        Http::fake(['smsflow.bd/*' => Http::response(['error' => 'insufficient balance'], 500)]);

        $this->expectException(SmsFailed::class);

        app(SmsSender::class)->send('+8801712345678', 'Hi', 'k-1');
    }

    public function test_a_connection_error_throws(): void
    {
        config(['services.smsflow.key' => 'sk_test']);
        Http::fake(['smsflow.bd/*' => Http::failedConnection()]);

        $this->expectException(SmsFailed::class);

        app(SmsSender::class)->send('+8801712345678', 'Hi', 'k-1');
    }

    public function test_without_a_key_nothing_is_sent(): void
    {
        config(['services.smsflow.key' => null]);
        Http::fake();

        $sender = app(SmsSender::class);
        $this->assertInstanceOf(LogSmsSender::class, $sender);
        $sender->send('+8801712345678', 'Hi', 'k-1');

        Http::assertNothingSent();
    }
}
