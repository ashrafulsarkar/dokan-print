<?php

use App\Models\User;

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('users without a shop are sent to shop onboarding', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('onboarding.shop'));
});

test('shop members see the order board', function () {
    fakeStorage();
    [$shop, $owner] = makeShop();

    $this->actingAs($owner)->get(route('dashboard'))->assertOk();
});
