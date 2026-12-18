<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Models\AuditLog;
use App\Models\GatewayInvoice;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\PaddleClient;
use App\Services\Billing\PaddleException;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayRegistry;
use App\Services\Payments\LocalBilling;
use App\Services\Payments\Payer;
use App\Support\InvoiceDocument;
use Illuminate\Http\Request;

/** A workspace's invoices and billing email: Owner and Billing members. */
class InvoiceController extends Controller
{
    public function index(Workspace $workspace)
    {
        $this->authorize('manageBilling', $workspace);

        return TransactionResource::collection(
            Transaction::with('container')->where('workspace_id', $workspace->id)->latest('billed_at')->paginate(25)
        );
    }

    public function pdf(Request $request, Transaction $transaction, PaddleClient $paddle)
    {
        abort_unless($transaction->workspace && $request->user()->can('manageBilling', $transaction->workspace), 403);

        try {
            return redirect()->away($paddle->invoicePdfUrl($transaction->paddle_id));
        } catch (PaddleException $e) {
            return response()->json(['message' => 'The invoice is not available yet. Try again in a minute.'], 502);
        }
    }

    public function account(Workspace $workspace)
    {
        $this->authorize('view', $workspace);
        $workspace->loadMissing(['billingAccount', 'owner']);

        return response()->json(['email' => $workspace->billingEmail(), 'can_manage' => request()->user()->can('manageBilling', $workspace)]);
    }

    public function updateEmail(Request $request, Workspace $workspace, BillingAccounts $accounts)
    {
        $this->authorize('manageBilling', $workspace);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:191']]);

        $before = $workspace->billingEmail();
        $account = $accounts->setBillingEmail($workspace, $data['email']);
        AuditLog::record('billing.email_changed', $workspace, $workspace, ['from' => $before, 'to' => $account->email]);

        return response()->json(['email' => $account->email, 'can_manage' => true]);
    }

    /** Invoices of every gateway except Paddle (taka renewals, Stripe payments), newest first. */
    public function gatewayInvoices(Workspace $workspace, GatewayRegistry $gateways)
    {
        $this->authorize('manageBilling', $workspace);
        $invoices = GatewayInvoice::with(['container', 'plan'])->where('workspace_id', $workspace->id)
            ->where('status', '!=', 'void')->latest('id')->limit(100)->get();

        return response()->json(['data' => $invoices->map(fn (GatewayInvoice $i) => [
            'id' => $i->id, 'number' => $i->number,
            'container' => $i->container ? ['id' => $i->container->id, 'name' => $i->container->name, 'deleted' => $i->container->trashed()] : null,
            'plan' => ['code' => $i->plan->code, 'name' => $i->plan->name], 'interval' => $i->interval,
            'amount_minor' => $i->amount_minor, 'currency' => $i->currency, 'status' => $i->status,
            'period_start' => $i->period_start, 'period_end' => $i->period_end, 'due_at' => $i->due_at,
            'paid_at' => $i->paid_at, 'paid_gateway' => $i->paid_gateway, 'reference' => $i->reference,
        ]),
            // Ways an open invoice can be paid now, and the phone number taka gateways already have.
            'gateways' => array_map(fn (string $key) => [
                'key' => $key, 'label' => $gateways->get($key)->label(), 'currency' => $gateways->get($key)->currency(), 'renews' => $gateways->get($key)->renews(),
            ], [...$gateways->enabledFor('USD'), ...$gateways->enabledFor('BDT')]),
            'billing_phone' => $workspace->billing_phone,
        ]);
    }

    /** Pay an open invoice: returns where to send the customer. */
    public function payGatewayInvoice(Request $request, GatewayInvoice $invoice, LocalBilling $billing)
    {
        $invoice->loadMissing('workspace.owner');
        $this->authorize('manageBilling', $invoice->workspace);
        $data = $request->validate([
            'gateway' => ['required', 'string'],
            'phone' => [$invoice->workspace->billing_phone ? 'nullable' : 'required', 'string', 'regex:/^\+?[0-9]{10,15}$/'],
        ]);
        $workspace = $invoice->workspace;
        if (! empty($data['phone'])) {
            $workspace->forceFill(['billing_phone' => $data['phone']])->save();
        }
        $payer = new Payer($request->user()->name, $workspace->billingEmail(), $workspace->billing_phone, $workspace->billing_country ?: 'BD');

        try {
            return response()->json(['redirect_url' => $billing->payInvoice($invoice, $data['gateway'], $payer)]);
        } catch (GatewayException $e) {
            report($e);

            return response()->json(['error' => 'gateway_error', 'message' => $e->getMessage()], 502);
        }
    }

    /** The invoice as the in-app page shows it. */
    public function gatewayInvoiceHtml(GatewayInvoice $invoice)
    {
        $this->authorizeDocument($invoice);

        return response(InvoiceDocument::html($invoice))->header('Content-Type', 'text/html; charset=utf-8');
    }

    public function gatewayInvoicePdf(GatewayInvoice $invoice)
    {
        $this->authorizeDocument($invoice);

        return response(InvoiceDocument::pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.InvoiceDocument::filename($invoice).'"',
        ]);
    }

    /** Owner and Billing members of the invoice's workspace; a void invoice doesn't exist for them. */
    private function authorizeDocument(GatewayInvoice $invoice): void
    {
        $invoice->loadMissing('workspace');
        abort_unless($invoice->workspace && request()->user()->can('manageBilling', $invoice->workspace), 403);
        abort_if($invoice->status === 'void', 404);
    }
}
