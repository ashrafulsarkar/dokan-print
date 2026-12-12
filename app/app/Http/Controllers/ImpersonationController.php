<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Back from "login as shop owner" to the super admin's own account (§11.4). */
class ImpersonationController extends Controller
{
    public function stop(Request $request): RedirectResponse
    {
        $adminId = $request->session()->pull('impersonator_id');
        $admin = $adminId ? User::query()->find($adminId) : null;
        abort_unless($admin?->is_super_admin, 403);

        Auth::login($admin);
        $request->session()->regenerate();
        $request->session()->forget('current_shop_id');

        return redirect()->route('admin.shops');
    }
}
