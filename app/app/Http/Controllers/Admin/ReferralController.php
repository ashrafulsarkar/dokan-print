<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReferralStatus;
use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Services\Referrals\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Referrals and the shops that refer most (§10.5). */
class ReferralController extends Controller
{
    public function index(ReferralService $referrals): Response
    {
        return Inertia::render('admin/Referrals', [
            'referrals' => Referral::query()->with(['referrer:id,name', 'referred:id,name'])->latest('id')->limit(200)->get()
                ->map(fn (Referral $r) => [
                    'id' => $r->id,
                    'referrer' => $r->referrer?->name,
                    'referred' => $r->referred?->name,
                    'status' => $r->status->value,
                    'rejected_reason' => $r->rejected_reason,
                    'qualified_at' => $r->qualified_at?->toIso8601String(),
                    'created_at' => $r->created_at->toIso8601String(),
                ]),
            'top' => $referrals->top(),
        ]);
    }

    public function reject(Request $request, Referral $referral, ReferralService $referrals): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        abort_if($referral->status === ReferralStatus::Rejected, 422);
        $referrals->reject($referral, $request->user(), $reason);

        return back();
    }
}
