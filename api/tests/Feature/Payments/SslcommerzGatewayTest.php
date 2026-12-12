<?php

namespace Tests\Feature\Payments;

use App\Services\Payments\GatewayException;
use App\Services\Payments\Gateways\SslcommerzGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\MakesGatewayInvoices;
use Tests\TestCase;

class SslcommerzGatewayTest extends TestCase
{
    use MakesGatewayInvoices;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.gateways.sslcommerz' => ['sandbox' => true, 'store_id' => 'store1', 'store_password' => 'store1@ssl']]);
    }

    public function test_start_posts_required_fields_and_returns_gateway_url(): void
    {
        Http::fake(['https://sandbox.sslcommerz.com/gwprocess/v4/api.php' => Http::response([
            'status' => 'SUCCESS', 'sessionkey' => 'SESS1', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/SESS1',
        ])]);
        $attempt = $this->gatewayAttempt('sslcommerz', 250000);

        $url = app(SslcommerzGateway::class)->start($attempt, $this->payer(), 'https://api.test/return');

        $this->assertSame('https://sandbox.sslcommerz.com/EasyCheckOut/SESS1', $url);
        $this->assertSame('SESS1', $attempt->refresh()->external_id);
        Http::assertSent(fn (Request $r) => $r->isForm() && $r['store_id'] === 'store1' && $r['store_passwd'] === 'store1@ssl'
            && $r['total_amount'] === '2500.00' && $r['currency'] === 'BDT' && $r['tran_id'] === $attempt->tran_id
            && $r['success_url'] === 'https://api.test/return' && $r['fail_url'] === 'https://api.test/return'
            && $r['cancel_url'] === 'https://api.test/return' && str_ends_with($r['ipn_url'], '/payments/ipn/sslcommerz')
            && $r['cus_email'] === 'ada@example.test' && $r['cus_phone'] === '01700000000'
            && $r['shipping_method'] === 'NO' && $r['product_profile'] === 'non-physical-goods' && $r['product_name'] === 'Trackr Pro plan');
    }

    public function test_start_failure_throws_reason(): void
    {
        Http::fake(['*' => Http::response(['status' => 'FAILED', 'failedreason' => 'Store Credential Error Or Store is De-active'])]);

        $this->expectException(GatewayException::class);
        $this->expectExceptionMessage('Store Credential Error');
        app(SslcommerzGateway::class)->start($this->gatewayAttempt('sslcommerz'), $this->payer(), 'https://api.test/r');
    }

    public function test_verify_valid_returns_paid_with_bank_reference(): void
    {
        $attempt = $this->gatewayAttempt('sslcommerz', 250000);
        Http::fake(['https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => Http::response([
            'status' => 'VALID', 'tran_id' => $attempt->tran_id, 'val_id' => 'VAL1', 'amount' => '2500.00',
            'currency_type' => 'BDT', 'bank_tran_id' => 'BANK77',
        ])]);

        $result = app(SslcommerzGateway::class)->verify($attempt, ['val_id' => 'VAL1', 'status' => 'VALID', 'tran_id' => $attempt->tran_id]);

        $this->assertSame('paid', $result->status);
        $this->assertSame(250000, $result->amountMinor);
        $this->assertSame('BDT', $result->currency);
        $this->assertSame('BANK77', $result->reference);
        Http::assertSent(fn (Request $r) => $r['val_id'] === 'VAL1' && $r['store_id'] === 'store1' && $r['format'] === 'json');
    }

    public function test_verify_rejects_other_tran_id(): void
    {
        $attempt = $this->gatewayAttempt('sslcommerz', 250000);
        Http::fake(['*' => Http::response(['status' => 'VALID', 'tran_id' => 'SOMEONE-ELSE', 'amount' => '2500.00', 'currency_type' => 'BDT'])]);

        $result = app(SslcommerzGateway::class)->verify($attempt, ['val_id' => 'VAL1']);

        $this->assertSame('failed', $result->status);
        $this->assertSame('tran_id_mismatch', $result->reason);
    }

    public function test_verify_without_val_id_is_failed_and_calls_nothing(): void
    {
        Http::fake();
        $attempt = $this->gatewayAttempt('sslcommerz');

        $this->assertSame('failed', app(SslcommerzGateway::class)->verify($attempt, ['status' => 'FAILED'])->status);
        $this->assertSame('canceled', app(SslcommerzGateway::class)->verify($attempt, ['status' => 'CANCELLED'])->status);
        Http::assertNothingSent();
    }

    public function test_connection_errors_do_not_carry_the_store_password(): void
    {
        config(['payments.gateways.sslcommerz.store_password' => 'sekret-pass']);
        Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out for https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php?val_id=V&store_passwd=sekret-pass'));
        $attempt = $this->gatewayAttempt('sslcommerz');

        try {
            app(SslcommerzGateway::class)->verify($attempt, ['val_id' => 'V']);
            $this->fail('expected a GatewayException');
        } catch (GatewayException $e) {
            $this->assertStringNotContainsString('sekret-pass', $e->getMessage());
            $this->assertNull($e->getPrevious());
        }
    }
}
