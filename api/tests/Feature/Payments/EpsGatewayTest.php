<?php

namespace Tests\Feature\Payments;

use App\Models\GatewayPaymentAttempt;
use App\Services\Payments\GatewayCredentials;
use App\Services\Payments\GatewayException;
use App\Services\Payments\Gateways\EpsGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\MakesGatewayInvoices;
use Tests\TestCase;

class EpsGatewayTest extends TestCase
{
    use MakesGatewayInvoices;

    private const BASE = 'https://sandboxpgapi.eps.com.bd';

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.gateways.eps' => [
            'sandbox' => true, 'username' => 'merchant@example.test', 'password' => 'pw', 'hash_key' => 'HASHKEY',
            'merchant_id' => 'm-1', 'store_id' => 's-1',
        ]]);
    }

    private function fake(array $extra = []): void
    {
        Http::fake($extra + [
            self::BASE.'/v1/Auth/GetToken' => Http::response(['token' => 'jwt', 'expireDate' => now()->addHour()->toIso8601String()]),
            self::BASE.'/v1/EPSEngine/InitializeEPS' => Http::response(['TransactionId' => 'EPS-T1', 'RedirectURL' => 'https://sandboxpg.eps.com.bd/pay/EPS-T1', 'ErrorMessage' => '', 'ErrorCode' => null]),
        ]);
    }

    public function test_new_credentials_get_a_new_token_not_the_cached_one(): void
    {
        $this->fake();
        $attempt = $this->gatewayAttempt('eps', 1000);
        app(EpsGateway::class)->start($attempt, $this->payer(), 'https://api.test/return');
        config(['payments.gateways.eps.password' => 'changed-in-the-admin-panel']);
        app(EpsGateway::class)->start($attempt, $this->payer(), 'https://api.test/return');

        $grants = collect(Http::recorded())->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/v1/Auth/GetToken'));
        $this->assertCount(2, $grants);
        $this->assertSame('changed-in-the-admin-panel', $grants->last()[0]['password']);
    }

    public function test_hash_matches_eps_reference(): void
    {
        $this->assertSame(base64_encode(hash_hmac('sha512', 'abc', 'key', true)), EpsGateway::hash('abc', 'key'));
    }

    public function test_start_sends_hashed_request_and_returns_redirect(): void
    {
        $this->fake();
        $attempt = $this->gatewayAttempt('eps', 250050);

        $url = app(EpsGateway::class)->start($attempt, $this->payer(), 'https://api.test/return');

        $this->assertSame('https://sandboxpg.eps.com.bd/pay/EPS-T1', $url);
        $this->assertSame('EPS-T1', $attempt->refresh()->external_id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/Auth/GetToken')
            && $r->header('x-hash')[0] === EpsGateway::hash('merchant@example.test', 'HASHKEY') && $r['userName'] === 'merchant@example.test');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/EPSEngine/InitializeEPS')
            && $r->header('x-hash')[0] === EpsGateway::hash($attempt->tran_id, 'HASHKEY')
            && $r->header('Authorization')[0] === 'Bearer jwt'
            && $r['merchantId'] === 'm-1' && $r['storeId'] === 's-1' && $r['merchantTransactionId'] === $attempt->tran_id
            && $r['transactionTypeId'] === 1 && $r['totalAmount'] === 2500.5 && $r['successUrl'] === 'https://api.test/return'
            && $r['customerPhone'] === '01700000000' && $r['productName'] === 'Trackr Pro plan');
    }

    public function test_a_plain_text_refusal_from_eps_is_shown_as_is(): void
    {
        // What EPS really answers when the return address isn't on the merchant's registered website.
        $this->fake([self::BASE.'/v1/EPSEngine/InitializeEPS' => Http::response(
            '"Warning: Invalid URL - Domain mismatch. Your Correct Url (BaseUrl): example.com"', 400, ['Content-Type' => 'application/json; charset=utf-8'])]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('EPS: Warning: Invalid URL - Domain mismatch. Your Correct Url (BaseUrl): example.com');
        app(EpsGateway::class)->start($this->gatewayAttempt('eps'), $this->payer(), 'https://api.test/r');
    }

    public function test_an_html_error_page_is_not_shown_to_the_customer(): void
    {
        $this->fake([self::BASE.'/v1/EPSEngine/InitializeEPS' => Http::response('<html><body>Bad Gateway</body></html>', 502)]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('EPS answered with HTTP 502 and no data.');
        app(EpsGateway::class)->start($this->gatewayAttempt('eps'), $this->payer(), 'https://api.test/r');
    }

    public function test_eps_transaction_ids_are_digits_only_as_its_guide_requires(): void
    {
        $id = GatewayPaymentAttempt::newTranId('eps');
        $this->assertMatchesRegularExpression('/^\d{10,40}$/', $id);
        $this->assertNotSame($id, GatewayPaymentAttempt::newTranId('eps'));
        $this->assertMatchesRegularExpression('/^\d{10,40}$/', $this->gatewayAttempt('eps')->tran_id);
        // Other gateways keep the ids they already use.
        $this->assertStringStartsWith('TRK', GatewayPaymentAttempt::newTranId('sslcommerz'));
    }

    public function test_the_return_address_can_go_through_the_domain_eps_has_registered(): void
    {
        // EPS only accepts return addresses on the merchant's registered website; that site's subdomain points back here.
        config(['payments.gateways.eps.return_base' => 'https://pay.example.com']);
        $this->fake();

        app(EpsGateway::class)->start($this->gatewayAttempt('eps'), $this->payer(), 'https://api.test/payments/return/123?x=1');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/EPSEngine/InitializeEPS')
            && $r['successUrl'] === 'https://pay.example.com/payments/return/123?x=1'
            && $r['failUrl'] === 'https://pay.example.com/payments/return/123?x=1'
            && $r['cancelUrl'] === 'https://pay.example.com/payments/return/123?x=1');
    }

    public function test_a_bare_host_or_trailing_slash_in_the_return_address_still_works(): void
    {
        config(['payments.gateways.eps.return_base' => 'pay.example.com/']);
        $this->fake();

        app(EpsGateway::class)->start($this->gatewayAttempt('eps'), $this->payer(), 'https://api.test/payments/return/123');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/v1/EPSEngine/InitializeEPS')
            && $r['successUrl'] === 'https://pay.example.com/payments/return/123');
    }

    public function test_the_return_address_is_a_setting_on_the_payment_gateways_page(): void
    {
        $field = GatewayCredentials::FIELDS['eps']['return_base'];
        $this->assertFalse($field['secret']);
        $this->assertSame(['payments.gateways.eps.return_base'], $field['config']);
        // Optional: an empty return address never counts as a missing key.
        config(['payments.gateways.eps.return_base' => '']);
        $this->assertSame([], app(EpsGateway::class)->missingKeys());
    }

    public function test_start_without_redirect_throws_eps_message(): void
    {
        $this->fake([self::BASE.'/v1/EPSEngine/InitializeEPS' => Http::response(['RedirectURL' => null, 'ErrorMessage' => 'Invalid store'])]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Invalid store');
        app(EpsGateway::class)->start($this->gatewayAttempt('eps'), $this->payer(), 'https://api.test/r');
    }

    public function test_verify_uses_status_api_not_browser_params(): void
    {
        $attempt = $this->gatewayAttempt('eps', 250000);
        $this->fake([self::BASE.'/v1/EPSEngine/CheckMerchantTransactionStatus*' => Http::response([
            'Status' => 'Failed', 'MerchantTransactionId' => $attempt->tran_id, 'TotalAmount' => '2500.00',
        ])]);

        $result = app(EpsGateway::class)->verify($attempt, ['Status' => 'Success', 'MerchantTransactionId' => $attempt->tran_id]);

        $this->assertSame('failed', $result->status);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'CheckMerchantTransactionStatus?merchantTransactionId='.$attempt->tran_id)
            && $r->header('x-hash')[0] === EpsGateway::hash($attempt->tran_id, 'HASHKEY'));
    }

    public function test_verify_success_returns_paid(): void
    {
        $attempt = $this->gatewayAttempt('eps', 250000);
        $this->fake([self::BASE.'/v1/EPSEngine/CheckMerchantTransactionStatus*' => Http::response([
            'Status' => 'Success', 'MerchantTransactionId' => $attempt->tran_id, 'TotalAmount' => '2500.00', 'EpsTransactionId' => 'EPS99',
        ])]);

        $result = app(EpsGateway::class)->verify($attempt, []);

        $this->assertSame('paid', $result->status);
        $this->assertSame(250000, $result->amountMinor);
        $this->assertSame('BDT', $result->currency);
        $this->assertSame('EPS99', $result->reference);
    }

    public function test_verify_cancel(): void
    {
        $attempt = $this->gatewayAttempt('eps');
        $this->fake([self::BASE.'/v1/EPSEngine/CheckMerchantTransactionStatus*' => Http::response(['Status' => 'Cancelled'])]);

        $this->assertSame('canceled', app(EpsGateway::class)->verify($attempt, [])->status);
    }
}
