<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ShopInvitation;
use App\Models\User;
use App\Services\Staff\StaffService;
use App\Support\CurrentShop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** স্টাফ (§8.7) — owner only. */
class StaffController extends Controller
{
    public function __construct(private CurrentShop $current, private StaffService $staff) {}

    public function index(): Response
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);

        return Inertia::render('shop/Staff', [
            'members' => $shop->users()->orderBy('shop_user.role')->orderBy('users.name')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->pivot->role,
                'joined_at' => $u->pivot->accepted_at,
                'is_owner' => $u->id === $shop->owner_id,
            ]),
            'invitations' => ShopInvitation::query()->whereNull('accepted_at')->latest('id')->get()->map(fn (ShopInvitation $i) => [
                'id' => $i->id,
                'email' => $i->email,
                'expires_at' => $i->expires_at->toIso8601String(),
                'expired' => ! $i->isPending(),
            ]),
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $this->staff->invite($shop, $data['email'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('staff.sent', ['email' => $data['email']])]);

        return back();
    }

    public function cancel(ShopInvitation $invitation): RedirectResponse
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);
        abort_unless($invitation->shop_id === $shop->id, 404);
        $invitation->delete();

        return back();
    }

    public function remove(User $user): RedirectResponse
    {
        $shop = $this->current->get();
        $this->authorize('manage', $shop);
        abort_unless($shop->users()->whereKey($user->id)->exists(), 404);
        $this->staff->remove($shop, $user);

        return back();
    }
}
