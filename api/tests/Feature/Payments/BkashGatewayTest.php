<?php

namespace Tests\Feature\Payments;

use App\Services\Payments\GatewayException;
use App\Services\Payments\Gateways\BkashGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\MakesGatewayInvoices;
use Tests\TestCase;

class BkashGatewayTest extends TestCase
{
    use MakesGatewayInvoices;

    private const BASE = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.gateways.bkash' => [
            'sandbox' => true, 'app_key' => 'appkey', 'app_secret' => 'appsecret', 'username' => 'user', 'password' => 'pass',
        ]]);
    }

    private function fake(array $extra = []): void
    {
        Http::fake($extra + [
            self::BASE.'/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok', 'refresh_token' => 'ref', 'expires_in' => 3600]),
            self::BASE.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR001', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=TR001']),
            self::BASE.'/execute' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR001', 'trxID' => 'TRX9', 'transactionStatus' => 'Completed', 'amount' => '500.00', 'currency' => 'BDT']),
        ]);
    }

    public function test_start_returns_bkash_url_and_stores_payment_id(): void
    {
        $this->fake();
        $attempt = $this->gatewayAttempt('bkash', 50000);

        $url = app(BkashGateway::class)->start($attempt, $this->payer(), 'https://api.test/return');

        $this->assertSame('https://sandbox.payment.bkash.com/?paymentId=TR001', $url);
        $this->assertSame('TR001', $attempt->refresh()->external_id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/token/grant')
            && $r->header('username')[0] === 'user' && $r['app_key'] === 'appkey');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/create')
            && $r->header('Authorization')[0] === 'tok' && $r->header('X-APP-Key')[0] === 'appkey'
            && $r['amount'] === '500.00' && $r['currency'] === 'BDT' && $r['intent'] === 'sale' && $r['mode'] === '0011'
            && $r['merchantInvoiceNumber'] === $attempt->tran_id && $r['callbackURL'] === 'https://api.test/return');
    }

    public function test_start_failure_throws_with_bkash_message(): void
    {
        $this->fake([self::BASE.'/create' => Http::response(['statusCode' => '2001', 'statusMessage' => 'Invalid App Key'])]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Invalid App Key');
        app(BkashGateway::class)->start($this->gatewayAttempt('bkash'), $this->payer(), 'https://api.test/return');
    }

    public function test_verify_success_executes_and_returns_paid(): void
    {
        $this->fake();
        $attempt = $this->gatewayAttempt('bkash');
        $attempt->update(['external_id' => 'TR001']);

        $result = app(BkashGateway::class)->verify($attempt, ['paymentID' => 'TR001', 'status' => 'success']);

        $this->assertSame('paid', $result->status);
        $this->assertSame(50000, $result->amountMinor);
        $this->assertSame('BDT', $result->currency);
        $this->assertSame('TRX9', $result->reference);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/execute') && $r['paymentID'] === 'TR001');
    }

    public function test_verify_cancel_makes_no_call(): void
    {
        $this->fake();
        $attempt = $this->gatewayAttempt('bkash');
        $attempt->update(['external_id' => 'TR001']);

        $result = app(BkashGateway::class)->verify($attempt, ['paymentID' => 'TR001', 'status' => 'cancel']);

        $this->assertSame('canceled', $result->status);
        Http::assertNothingSent();
    }

    public function test_verify_ignores_a_payment_id_that_is_not_the_attempts(): void
    {
        $this->fake();
        $attempt = $this->gatewayAttempt('bkash');
        $attempt->update(['external_id' => 'TR001']);

        $result = app(BkashGateway::class)->verify($attempt, ['paymentID' => 'OTHER', 'status' => 'success']);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/execute') && $r['paymentID'] === 'TR001');
        $this->assertSame('paid', $result->status);
    }

    public function test_already_executed_falls_back_to_status_query(): void
    {
        $this->fake([
            self::BASE.'/execute' => Http::response(['statusCode' => '2062', 'statusMessage' => 'The payment has already been completed']),
            self::BASE.'/payment/status' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR001', 'trxID' => 'TRX9', 'transactionStatus' => 'Completed', 'amount' => '500', 'currency' => 'BDT']),
        ]);
        $attempt = $this->gatewayAttempt('bkash');
        $attempt->update(['external_id' => 'TR001']);

        $result = app(BkashGateway::class)->verify($attempt, ['paymentID' => 'TR001', 'status' => 'success']);

        $this->assertSame('paid', $result->status);
        $this->assertSame(50000, $result->amountMinor);
    }

    public function test_token_is_cached(): void
    {
        $this->fake();
        $gateway = app(BkashGateway::class);
        $gateway->start($this->gatewayAttempt('bkash'), $this->payer(), 'https://api.test/r');
        $gateway->start($this->gatewayAttempt('bkash'), $this->payer(), 'https://api.test/r');

        Http::assertSentCount(3);
    }

    public function test_missing_keys_and_currency(): void
    {
        config(['payments.gateways.bkash.app_secret' => '']);
        $gateway = app(BkashGateway::class);

        $this->assertSame(['BKASH_APP_SECRET'], $gateway->missingKeys());
        $this->assertSame('BDT', $gateway->currency());
        $this->assertSame('invoice', $gateway->renews());
    }
}
