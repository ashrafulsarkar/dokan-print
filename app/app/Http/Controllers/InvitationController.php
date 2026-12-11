<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Services\Staff\StaffService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The link in the staff invitation email (§8.7). */
class InvitationController extends Controller
{
    public function __construct(private StaffService $staff) {}

    public function show(Request $request, string $token): Response
    {
        $invitation = $this->staff->find($token);
        $shop = $invitation ? Shop::query()->find($invitation->shop_id) : null;

        if (! $request->user()) {
            // After signing in or registering, Fortify sends them back here.
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return Inertia::render('auth/Invitation', [
            'token' => $token,
            'valid' => $invitation?->isPending() ?? false,
            'email' => $invitation?->email,
            'shop' => $shop?->name,
            'signed_in_as' => $request->user()?->email,
            'matches' => $invitation && $request->user() && mb_strtolower($request->user()->email) === $invitation->email,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        abort_unless($request->user(), 403);
        $invitation = $this->staff->find($token);
        abort_unless($invitation, 404);

        $shop = $this->staff->accept($invitation, $request->user());
        $request->session()->put('current_shop_id', $shop->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('staff.joined', ['shop' => $shop->name])]);

        return to_route('dashboard');
    }
}
