<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\GatewayPaymentAttempt;
use App\Services\Payments\LocalBilling;
use Illuminate\Http\Request;

/**
 * Where a gateway sends the customer back (and where SSLCommerz posts its IPN). Whatever the request says,
 * the payment is checked with the gateway itself before anything changes.
 */
class PaymentReturnController extends Controller
{
    public function __construct(private readonly LocalBilling $billing) {}

    public function back(Request $request, string $tranId)
    {
        $attempt = GatewayPaymentAttempt::where('tran_id', $tranId)->firstOrFail();
        $outcome = $this->complete($attempt, $request->all());
        $invoice = $attempt->invoice()->with('container')->first();
        $front = rtrim(config('platform.frontend_url'), '/');
        $path = $invoice->container && ! $invoice->container->trashed() ? "/app/containers/{$invoice->container->id}" : '/app/billing';

        return redirect()->away("{$front}{$path}?payment={$outcome}");
    }

    public function ipn(Request $request, string $gateway)
    {
        abort_unless($gateway === 'sslcommerz', 404);
        $attempt = GatewayPaymentAttempt::where('gateway', $gateway)->where('tran_id', (string) $request->input('tran_id'))->firstOrFail();
        $outcome = $this->complete($attempt, $request->all());

        return response()->json(['ok' => true, 'status' => $outcome]);
    }

    private function complete(GatewayPaymentAttempt $attempt, array $params): string
    {
        try {
            $attempt = $this->billing->complete($attempt, $params);
        } catch (\Throwable $e) {
            report($e);

            return 'failed';
        }

        return match ($attempt->status) {
            'paid' => 'paid', 'canceled' => 'canceled', 'started' => 'pending', default => 'failed',
        };
    }
}
