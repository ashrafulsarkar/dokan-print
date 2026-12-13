<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LoginResponse as FortifyLoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * After signing in (password, 2FA code or passkey) super admins land on /admin, everyone
 * else on the shop dashboard. A page the user was sent away from still wins.
 */
class LoginResponse implements FortifyLoginResponse, PasskeyLoginResponse, TwoFactorLoginResponse
{
    /** @param 'password'|'two_factor'|'passkey' $via which login form answered */
    public function __construct(private string $via = 'password') {}

    public function toResponse($request): Response
    {
        $redirect = redirect()->intended($request->user()?->is_super_admin
            ? route('admin.dashboard', absolute: false)
            : Fortify::redirects('login'));

        if (! $request->wantsJson()) {
            return $redirect;
        }

        // The JSON each login form expects, as Fortify and Passkeys send it.
        return match ($this->via) {
            'passkey' => new JsonResponse(['redirect' => $redirect->getTargetUrl()]),
            'two_factor' => new JsonResponse('', 204),
            default => new JsonResponse(['two_factor' => false]),
        };
    }
}
