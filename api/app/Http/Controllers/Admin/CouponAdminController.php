<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminCouponResource;
use App\Models\Coupon;
use App\Support\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Coupon codes: a discount on a customer's first payment. Renewals bill the plan's price. */
class CouponAdminController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $list = Coupon::query()
            ->withCount('redeemed')
            ->when($request->string('q')->trim()->value(), fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('code', 'like', "%{$term}%")->orWhere('note', 'like', "%{$term}%")))
            ->latest('id')
            ->paginate(25);

        return AdminCouponResource::collection($list);
    }

    public function show(Coupon $coupon): AdminCouponResource
    {
        return new AdminCouponResource($coupon->load(['redeemed' => fn ($q) => $q->with(['workspace', 'invoice'])->latest('redeemed_at')->limit(200)]));
    }

    public function store(Request $request): JsonResponse
    {
        $coupon = Coupon::create($this->validated($request));
        AdminAudit::record('coupon.created', $coupon, null, ['code' => $coupon->code, 'discount' => $coupon->label()]);

        return (new AdminCouponResource($coupon))->response()->setStatusCode(201);
    }

    public function update(Request $request, Coupon $coupon): AdminCouponResource
    {
        $coupon->fill($this->validated($request, $coupon));
        $changed = array_keys($coupon->getDirty());
        $coupon->save();
        if ($changed) {
            AdminAudit::record('coupon.updated', $coupon, null, ['code' => $coupon->code, 'fields' => $changed]);
        }

        return new AdminCouponResource($coupon);
    }

    /** A code somebody paid with stays, so its invoices and history keep their coupon: switch it off instead. */
    public function destroy(Coupon $coupon): Response
    {
        if ($coupon->redeemed()->exists()) {
            throw ValidationException::withMessages(['coupon' => 'Customers have paid with this code. Switch it off instead of deleting it.']);
        }
        AdminAudit::record('coupon.deleted', $coupon, null, ['code' => $coupon->code]);
        $coupon->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Coupon $coupon = null): array
    {
        $request->merge(['code' => Coupon::normalize((string) $request->input('code'))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/', Rule::unique('coupons', 'code')->ignore($coupon)],
            'note' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(Coupon::TYPES)],
            'value' => ['required', 'integer', 'min:1', $request->input('type') === 'percent' ? 'max:99' : 'max:100000000'],
            'currency' => ['nullable', 'required_if:type,fixed', Rule::in(Coupon::CURRENCIES)],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'new_customers_only' => ['required', 'boolean'],
            'active' => ['required', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
        ], [
            'code.regex' => 'Use letters, digits, dashes and underscores only.',
            'code.unique' => 'There is already a coupon with this code.',
            'value.max' => $request->input('type') === 'percent' ? 'A percentage can be 99 at most: a coupon cannot make the first payment free.' : 'This amount is too large.',
        ]);
        if ($data['type'] === 'percent') {
            $data['currency'] = null;
        }

        return $data;
    }
}
