<?php

namespace App\Services\Staff;

use App\Enums\ShopRole;
use App\Models\Shop;
use App\Models\ShopInvitation;
use App\Models\User;
use App\Notifications\StaffInvitation;
use App\Services\Billing\Entitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * স্টাফ (§8.7): the owner invites by email; the person opens the link, signs in or registers
 * with that email, and joins the shop as Staff. Staff work on orders; prices, profile,
 * devices, services and staff stay with the owner (§4). Plan limits come in phase 3.
 */
class StaffService
{
    public const INVITE_DAYS = 7;

    public function invite(Shop $shop, string $email, User $by): ShopInvitation
    {
        $email = mb_strtolower(trim($email));

        if ($shop->users()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('staff.already_member')]);
        }

        // Plan staff limit (§10.2): members other than the owner plus open invitations.
        $used = $shop->users()->wherePivot('role', ShopRole::Staff->value)->count()
            + ShopInvitation::withoutGlobalScopes()->where('shop_id', $shop->id)->whereNull('accepted_at')->where('expires_at', '>', now())->where('email', '!=', $email)->count();

        if (! app(Entitlements::class)->withinLimit($shop, 'staff', $used)) {
            throw ValidationException::withMessages(['email' => __('billing.limit_reached.staff', ['n' => $shop->plan()->limit('staff')])]);
        }

        $token = Str::random(48);

        $invitation = DB::transaction(function () use ($shop, $email, $by, $token) {
            // A new invite replaces an older unanswered one for the same address.
            ShopInvitation::withoutGlobalScopes()->where('shop_id', $shop->id)->where('email', $email)->whereNull('accepted_at')->delete();

            return ShopInvitation::create([
                'shop_id' => $shop->id,
                'email' => $email,
                'role' => ShopRole::Staff->value,
                'token_hash' => hash('sha256', $token),
                'invited_by' => $by->id,
                'expires_at' => now()->addDays(self::INVITE_DAYS),
            ]);
        });

        Notification::route('mail', $email)->notify(new StaffInvitation($shop, route('invitations.show', $token), $by->name));

        return $invitation;
    }

    public function find(string $token): ?ShopInvitation
    {
        return ShopInvitation::withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();
    }

    /** Join the shop. The signed-in account must be the invited email address. */
    public function accept(ShopInvitation $invitation, User $user): Shop
    {
        if (! $invitation->isPending()) {
            throw ValidationException::withMessages(['invitation' => __('staff.expired')]);
        }

        if (mb_strtolower($user->email) !== $invitation->email) {
            throw ValidationException::withMessages(['invitation' => __('staff.wrong_account', ['email' => $invitation->email])]);
        }

        $shop = Shop::query()->findOrFail($invitation->shop_id);

        DB::transaction(function () use ($shop, $user, $invitation) {
            if (! $shop->users()->whereKey($user->id)->exists()) {
                $shop->users()->attach($user->id, [
                    'role' => $invitation->role,
                    'invited_at' => $invitation->created_at,
                    'accepted_at' => now(),
                ]);
            }

            $invitation->forceFill(['accepted_at' => now()])->save();

            // The link arrived in this inbox, which proves the address.
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
            }
        });

        return $shop;
    }

    public function remove(Shop $shop, User $member): void
    {
        if ($member->id === $shop->owner_id) {
            throw ValidationException::withMessages(['user' => __('staff.cannot_remove_owner')]);
        }

        $shop->users()->detach($member->id);
    }
}
