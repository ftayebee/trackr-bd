<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminCustomerInviteResource;
use App\Models\CustomerInvite;
use App\Models\User;
use App\Services\Admin\CustomerInvites;
use App\Support\BillingPeriods;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** New customers invited by an admin on a chosen plan, each with the plan's first invoice. */
class CustomerInviteAdminController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $list = CustomerInvite::query()
            ->with(['user', 'workspace', 'plan', 'invoice', 'inviter'])
            ->when($request->string('q')->trim()->value(), fn ($q, $term) => $q->whereHas('user', fn ($u) => $u
                ->where('email', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%")))
            ->latest()
            ->paginate(25);

        return AdminCustomerInviteResource::collection($list);
    }

    public function store(Request $request, CustomerInvites $invites): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique(User::class, 'email')],
            'company' => ['nullable', 'string', 'max:120'],
            'plan' => ['required', 'string', Rule::exists('plans', 'code')],
            'interval' => ['required', Rule::in(BillingPeriods::ALL)],
            'due_days' => ['required', 'integer', Rule::in([3, 7, 14, 30])],
            'container_name' => ['nullable', 'string', 'max:80'],
            'message' => ['nullable', 'string', 'max:2000'],
            'plan_request_id' => ['nullable', 'integer', Rule::exists('plan_requests', 'id')],
        ], [
            'email.unique' => 'This email already has a Trackr account. Open that customer and use New invoice or Offer a plan instead.',
        ]);

        $invite = $invites->create($data, $request->user());

        return (new AdminCustomerInviteResource($invite->load(['user', 'workspace', 'plan', 'invoice', 'inviter'])))
            ->response()->setStatusCode(201);
    }

    public function resend(CustomerInvite $customerInvite, CustomerInvites $invites): AdminCustomerInviteResource
    {
        return new AdminCustomerInviteResource($invites->resend($customerInvite)->load(['user', 'workspace', 'plan', 'invoice', 'inviter']));
    }
}
