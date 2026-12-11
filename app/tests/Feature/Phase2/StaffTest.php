<?php

use App\Models\ShopInvitation;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    [$this->shop, $this->owner] = makeShop();
    Notification::fake();
});

function inviteLink(): string
{
    $url = null;
    Notification::assertSentTo(new AnonymousNotifiable, StaffInvitation::class, function ($n, $channels, $notifiable) use (&$url) {
        $url = (fn () => $this->url)->call($n);

        return true;
    });

    return $url;
}

test('the owner invites by email and the invitee joins as staff', function () {
    $this->actingAs($this->owner)->post(route('shop.staff.invite'), ['email' => 'Karim@Example.com'])->assertRedirect();

    $invitation = ShopInvitation::withoutGlobalScopes()->sole();
    expect($invitation->email)->toBe('karim@example.com');
    $url = inviteLink();

    $karim = User::factory()->unverified()->create(['email' => 'karim@example.com']);
    $this->actingAs($karim)->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('matches', true));
    $this->post(route('invitations.accept', basename($url)))->assertRedirect(route('dashboard'));

    expect($this->shop->roleOf($karim)?->value)->toBe('staff')
        ->and($karim->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and($invitation->fresh()->accepted_at)->not->toBeNull();

    // Used links do not work twice.
    $other = User::factory()->create(['email' => 'karim2@example.com']);
    $this->actingAs($other)->get($url)->assertInertia(fn ($page) => $page->component('auth/Invitation', false)->where('valid', false));
});

test('a guest is sent to sign in and comes back to the invitation', function () {
    $this->actingAs($this->owner)->post(route('shop.staff.invite'), ['email' => 'new@example.com']);
    $url = inviteLink();
    auth()->logout();

    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('auth/Invitation', false)->where('valid', true)->where('email', 'new@example.com'));
    expect(session('url.intended'))->toBe($url);
});

test('the invitation only works for the invited email', function () {
    $this->actingAs($this->owner)->post(route('shop.staff.invite'), ['email' => 'karim@example.com']);
    $url = inviteLink();
    $token = basename($url);

    $stranger = User::factory()->create(['email' => 'stranger@example.com']);
    $this->actingAs($stranger)->post(route('invitations.accept', $token))->assertSessionHasErrors('invitation');

    expect($this->shop->roleOf($stranger))->toBeNull();
});

test('expired invitations are refused', function () {
    $this->actingAs($this->owner)->post(route('shop.staff.invite'), ['email' => 'karim@example.com']);
    $token = basename(inviteLink());
    $this->travel(8)->days();

    $karim = User::factory()->create(['email' => 'karim@example.com']);
    $this->actingAs($karim)->post(route('invitations.accept', $token))->assertSessionHasErrors('invitation');
});

test('staff work on orders but not on shop settings', function () {
    $staff = makeStaff($this->shop);
    $this->actingAs($staff);

    $this->get(route('dashboard'))->assertOk();
    $this->get(route('dashboard.credit'))->assertOk();
    $this->get(route('dashboard.saved-photos'))->assertOk();

    foreach (['shop.pricing', 'shop.profile', 'shop.devices', 'shop.services', 'shop.staff'] as $route) {
        $this->get(route($route))->assertForbidden();
    }

    $this->post(route('shop.staff.invite'), ['email' => 'x@example.com'])->assertForbidden();
});

test('the owner removes staff but can never remove themself', function () {
    $staff = makeStaff($this->shop);
    $this->actingAs($this->owner);

    $this->delete(route('shop.staff.destroy', $this->owner))->assertSessionHasErrors('user');
    $this->delete(route('shop.staff.destroy', $staff))->assertRedirect();

    expect($this->shop->roleOf($staff))->toBeNull();
    $this->actingAs($staff)->get(route('dashboard'))->assertRedirect(route('onboarding.shop'));
});
