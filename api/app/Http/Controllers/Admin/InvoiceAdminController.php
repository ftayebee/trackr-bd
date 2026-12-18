<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminTransactionResource;
use App\Models\BillingAccount;
use App\Models\Container;
use App\Models\Plan;
use App\Models\Transaction;
use App\Services\Billing\ManualInvoices;
use App\Services\Billing\PaddleClient;
use App\Services\Billing\PaddleException;
use App\Services\Payments\GatewayRegistry;
use App\Services\Payments\LocalBilling;
use App\Support\AdminAudit;
use App\Support\BillingPeriods;
use App\Support\PlatformEvents;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InvoiceAdminController extends Controller
{
    public function __construct(private readonly PaddleClient $paddle) {}

    public function index(Request $request)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'status' => ['nullable', 'string'], 'q' => ['nullable', 'string', 'max:191'], 'workspace' => ['nullable', 'uuid'],
        ]);

        $page = Transaction::with(['billable', 'workspace', 'container'])
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($data['workspace'] ?? null, fn ($q, $w) => $q->where('workspace_id', $w))
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('billed_at', '>=', now()->parse($d)->startOfDay()))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('billed_at', '<=', now()->parse($d)->endOfDay()))
            ->when(trim($data['q'] ?? ''), fn ($q, string $term) => $q->where(fn ($w) => $w
                ->where('invoice_number', 'like', "%{$term}%")
                ->orWhere('paddle_id', $term)
                ->orWhereHas('workspace', fn ($ws) => $ws->where('name', 'like', "%{$term}%"))
                ->orWhereHasMorph('billable', [BillingAccount::class], fn ($b) => $b->where('email', 'like', "%{$term}%"))))
            ->latest('billed_at')
            ->paginate(25)->withQueryString();

        return AdminTransactionResource::collection($page);
    }

    /** One invoice with its line items from Paddle (needed for a partial refund). */
    public function show(Transaction $transaction)
    {
        $items = [];
        try {
            foreach ($this->paddle->getTransaction($transaction->paddle_id)['details']['line_items'] ?? [] as $line) {
                $items[] = [
                    'id' => $line['id'],
                    'description' => $line['product']['name'] ?? $line['price_id'] ?? 'Item',
                    'quantity' => $line['quantity'] ?? 1,
                    'total_cents' => (int) ($line['totals']['total'] ?? 0),
                ];
            }
        } catch (PaddleException) {
            // Line items are a convenience; the invoice itself still shows.
        }

        return (new AdminTransactionResource($transaction->load(['billable', 'workspace', 'container'])))->additional(['data' => ['items' => $items]]);
    }

    public function pdf(Transaction $transaction)
    {
        try {
            return redirect()->away($this->paddle->invoicePdfUrl($transaction->paddle_id));
        } catch (PaddleException $e) {
            return response()->json(['message' => 'Paddle: '.$e->getMessage()], 502);
        }
    }

    public function refund(Request $request, Transaction $transaction)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['full', 'partial'])],
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required_if:type,partial', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'string'],
            'items.*.amount_cents' => ['required', 'integer', 'min:1'],
        ]);
        if ($transaction->status !== 'completed') {
            return response()->json(['message' => 'Only a paid (completed) invoice can be refunded.'], 422);
        }

        $body = ['action' => 'refund', 'type' => $data['type'], 'transaction_id' => $transaction->paddle_id, 'reason' => $data['reason']];
        if ($data['type'] === 'partial') {
            $body['items'] = array_map(fn ($i) => ['item_id' => $i['item_id'], 'type' => 'partial', 'amount' => (string) $i['amount_cents']], $data['items']);
        }

        try {
            $adjustment = $this->paddle->createAdjustment($body);
        } catch (PaddleException $e) {
            return response()->json(['message' => 'Paddle refused the refund: '.$e->getMessage()], 422);
        }

        $transaction->forceFill(['refund_status' => $adjustment['status'] ?? 'pending_approval'])->save();
        $amount = $data['type'] === 'full' ? (int) $transaction->total : array_sum(array_column($data['items'], 'amount_cents'));
        AdminAudit::record('invoice.refund_requested', $transaction->workspace ?? $transaction, $transaction->workspace, [
            'transaction' => $transaction->paddle_id, 'type' => $data['type'], 'amount_cents' => $amount, 'reason' => $data['reason'],
        ]);
        PlatformEvents::fire('refund.created', [
            'transaction' => $transaction->paddle_id,
            'amount_cents' => $amount,
            'summary' => sprintf('Refund of %s requested on %s: %s', number_format($amount / 100, 2), $transaction->invoice_number ?? $transaction->paddle_id, $data['reason']),
        ]);

        return new AdminTransactionResource($transaction->load(['billable', 'workspace', 'container']));
    }

    public function manual(Request $request, ManualInvoices $invoices)
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['one_off', 'container_plan'])],
            'workspace_id' => ['required', 'uuid', Rule::exists('workspaces', 'id')->whereNull('deleted_at')],
            'billing_email' => ['required', 'email:rfc', 'max:191'],
            'due_days' => ['required', 'integer', Rule::in([7, 14, 30])],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha'],
            'items' => ['required_if:kind,one_off', 'array', 'min:1', 'max:20'],
            'items.*.description' => ['required', 'string', 'max:200'],
            'items.*.amount_cents' => ['required', 'integer', 'min:50', 'max:100000000'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'container_id' => ['required_if:kind,container_plan', 'nullable', 'uuid'],
            'plan' => ['required_if:kind,container_plan', 'nullable', 'string', Rule::exists('plans', 'code')],
            'interval' => ['required_if:kind,container_plan', 'nullable', Rule::in(BillingPeriods::ALL)],
        ]);

        // Paddle not connected: a plan invoice goes out in taka instead; custom one-off lines need Paddle.
        if (! app(GatewayRegistry::class)->enabled('paddle')) {
            if ($data['kind'] !== 'container_plan') {
                throw ValidationException::withMessages(['kind' => 'One-off charges are billed through Paddle, which is not connected. Use "Invoiced plan for a container" instead.']);
            }
            $container = Container::where('workspace_id', $data['workspace_id'])->find($data['container_id']);
            if (! $container) {
                throw ValidationException::withMessages(['container_id' => 'That container is not in this customer\'s workspace.']);
            }
            $invoice = app(LocalBilling::class)->issueManual($container, Plan::where('code', $data['plan'])->firstOrFail(), $data['interval'], (int) $data['due_days']);
            AdminAudit::record('invoice.issued', $invoice, $container->workspace, ['number' => $invoice->number, 'amount_minor' => $invoice->amount_minor, 'currency' => $invoice->currency]);

            return response()->json(['transaction_id' => null, 'checkout_url' => null, 'invoice' => ['id' => $invoice->id, 'number' => $invoice->number]], 201);
        }
        if (! in_array($data['interval'] ?? 'month', BillingPeriods::USD, true)) {
            throw ValidationException::withMessages(['interval' => 'Paddle bills monthly or yearly only.']);
        }

        try {
            return response()->json($invoices->create($data, $request->user()), 201);
        } catch (PaddleException|\Laravel\Paddle\Exceptions\PaddleException $e) {
            return response()->json(['message' => 'Paddle refused the invoice: '.$e->getMessage()], 422);
        }
    }
}
