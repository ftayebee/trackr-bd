<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Models\AuditLog;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\PaddleClient;
use App\Services\Billing\PaddleException;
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
}
