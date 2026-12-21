<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Support\InvoiceDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Subscriptions and invoices of every gateway except Paddle, for the admin billing pages. */
class GatewayBillingAdminController extends Controller
{
    public function subscriptions(Request $request)
    {
        $page = GatewaySubscription::with(['workspace', 'container', 'plan'])
            ->when($request->query('gateway'), fn ($q, $g) => $q->where('gateway', $g))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('workspace'), fn ($q, $w) => $q->where('workspace_id', $w))
            ->when($request->string('q')->trim()->value(), fn ($q, string $term) => $this->search($q, $term))
            ->latest('id')->paginate(25)->withQueryString();

        return response()->json([
            'data' => $page->getCollection()->map(fn (GatewaySubscription $s) => [
                'id' => $s->id, 'gateway' => $s->gateway, 'status' => $s->status, 'currency' => $s->currency,
                'amount_minor' => $s->amount_minor, 'interval' => $s->interval,
                'plan' => ['code' => $s->plan->code, 'name' => $s->plan->name],
                'workspace' => ['id' => $s->workspace_id, 'name' => $s->workspace?->name],
                'container' => $s->container ? ['id' => $s->container->id, 'name' => $s->container->name, 'deleted' => $s->container->trashed()] : null,
                'current_period_end' => $s->current_period_end, 'cancel_at_period_end' => $s->cancel_at_period_end,
                'grace_ends_at' => $s->grace_ends_at, 'external_id' => $s->external_id, 'created_at' => $s->created_at,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    public function invoices(Request $request)
    {
        $page = GatewayInvoice::with(['workspace', 'container', 'plan'])
            ->when($request->query('gateway'), fn ($q, $g) => $q->where(fn ($w) => $w->where('paid_gateway', $g)
                ->orWhereHas('subscription', fn ($s) => $s->where('gateway', $g))))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('workspace'), fn ($q, $w) => $q->where('workspace_id', $w))
            ->when($request->string('q')->trim()->value(), fn ($q, string $term) => $this->search($q, $term, invoices: true))
            ->latest('id')->paginate(25)->withQueryString();

        return response()->json([
            'data' => $page->getCollection()->map(fn (GatewayInvoice $i) => [
                'id' => $i->id, 'number' => $i->number, 'status' => $i->status, 'currency' => $i->currency,
                'amount_minor' => $i->amount_minor, 'interval' => $i->interval,
                'plan' => ['code' => $i->plan->code, 'name' => $i->plan->name],
                'workspace' => ['id' => $i->workspace_id, 'name' => $i->workspace?->name],
                'container' => $i->container ? ['id' => $i->container->id, 'name' => $i->container->name, 'deleted' => $i->container->trashed()] : null,
                'period_start' => $i->period_start, 'period_end' => $i->period_end, 'due_at' => $i->due_at,
                'paid_at' => $i->paid_at, 'paid_gateway' => $i->paid_gateway, 'reference' => $i->reference,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    /**
     * Matches the customer (workspace name, owner or billing email), the container (name or public id) and, for
     * invoices, the invoice number.
     */
    private function search(Builder $query, string $term, bool $invoices = false): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $q) use ($like, $term, $invoices) {
            $q->whereHas('workspace', fn (Builder $w) => $w->where('name', 'like', $like)
                ->orWhereHas('owner', fn (Builder $o) => $o->where('email', 'like', $like))
                ->orWhereHas('billingAccount', fn (Builder $b) => $b->where('email', 'like', $like)))
                ->orWhereHas('container', fn (Builder $c) => $c->withTrashed()->where('name', 'like', $like)->orWhere('public_id', $term));
            if ($invoices) {
                $q->orWhere('number', $term);
            }
        });
    }

    /** Any invoice, void ones included, as the customer sees it. */
    public function invoiceHtml(GatewayInvoice $invoice)
    {
        return response(InvoiceDocument::html($invoice))->header('Content-Type', 'text/html; charset=utf-8');
    }

    public function invoicePdf(GatewayInvoice $invoice)
    {
        return response(InvoiceDocument::pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.InvoiceDocument::filename($invoice).'"',
        ]);
    }
}
