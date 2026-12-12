<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DomainStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminTransactionResource;
use App\Models\Container;
use App\Models\Domain;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\Transaction;
use App\Models\Workspace;

class OverviewAdminController extends Controller
{
    public function __invoke()
    {
        $paying = Subscription::query()->with('items')->whereIn('status', ['active', 'trialing', 'past_due'])->get();
        $prices = PlanPrice::query()
            ->whereIn('paddle_price_id', $paying->map(fn (Subscription $s) => $s->items->first()?->price_id)->filter()->unique())
            ->get()->keyBy('paddle_price_id');
        $mrr = $paying->sum(fn (Subscription $s) => $s->mrrCents($prices->get($s->items->first()?->price_id)));

        $failing = array_map(fn (DomainStatus $s) => $s->value, array_filter(DomainStatus::cases(), fn (DomainStatus $s) => $s->isFailure()));

        return [
            'customers' => [
                'total' => Workspace::count(),
                'new_7d' => Workspace::where('created_at', '>=', now()->subDays(7))->count(),
                'new_30d' => Workspace::where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'subscriptions' => [
                'active' => $paying->whereIn('status', ['active', 'trialing'])->count(),
                'past_due' => $paying->where('status', 'past_due')->count(),
            ],
            'mrr_cents' => $mrr,
            'containers_by_status' => Container::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n),
            'failing_domains' => Domain::where('kind', 'custom')->whereIn('status', $failing)->count(),
            'containers_over_limit' => Container::whereIn('limit_state', ['warn_100', 'grace', 'blocked'])->count(),
            'recent_transactions' => AdminTransactionResource::collection(
                Transaction::with(['billable', 'workspace', 'container'])->latest('billed_at')->latest('id')->limit(10)->get()
            ),
            'recent_signups' => Workspace::query()->with('owner:id,name,email')->latest('created_at')->limit(10)->get()
                ->map(fn (Workspace $w) => [
                    'id' => $w->id,
                    'name' => $w->name,
                    'owner' => $w->owner ? ['id' => $w->owner->id, 'name' => $w->owner->name, 'email' => $w->owner->email] : null,
                    'created_at' => $w->created_at,
                ]),
        ];
    }
}
