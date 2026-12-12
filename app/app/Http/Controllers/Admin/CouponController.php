<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CouponRequest;
use App\Models\Coupon;
use App\Models\Plan;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Coupons (§11.3). */
class CouponController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): Response
    {
        return Inertia::render('admin/Coupons', [
            'coupons' => Coupon::query()->latest('id')->get()->map(fn (Coupon $c) => [
                ...$c->toArray(),
                'value' => $c->type->value === 'percent' ? $c->value : $c->value / 100,
                'expires_at' => $c->expires_at?->format('Y-m-d'),
            ]),
            'plans' => Plan::query()->orderBy('sort_order')->get(['id', 'slug', 'name']),
        ]);
    }

    public function store(CouponRequest $request): RedirectResponse
    {
        $coupon = Coupon::query()->create($request->couponData());
        $this->audit->log('coupon.created', $coupon, null, $coupon->toArray(), $request->user());

        return back();
    }

    public function update(CouponRequest $request, Coupon $coupon): RedirectResponse
    {
        $before = $coupon->toArray();
        $coupon->update($request->couponData());
        [$was, $now] = $this->audit->diff($before, $coupon->fresh()->toArray());
        $this->audit->log('coupon.updated', $coupon, $was, $now, $request->user());

        return back();
    }

    public function destroy(Request $request, Coupon $coupon): RedirectResponse
    {
        // Used coupons stay for the payment history; they are only switched off.
        if ($coupon->used_count > 0) {
            $coupon->update(['is_active' => false]);
        } else {
            $coupon->delete();
        }

        $this->audit->log('coupon.deleted', $coupon, $coupon->toArray(), null, $request->user());

        return back();
    }
}
