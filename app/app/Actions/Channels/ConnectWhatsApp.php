<?php

namespace App\Actions\Channels;

use App\Models\Shop;
use App\Models\WhatsAppAccount;
use App\Services\Channels\WhatsApp\WhatsAppClient;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Finish Embedded Signup: trade the code for the shop's token, subscribe our app to the
 * shop's WABA, register a brand-new number (a Coexistence number is already live in the
 * Business app), and keep it.
 */
class ConnectWhatsApp
{
    public function __construct(private WhatsAppClient $client) {}

    /** @param  array{code: string, waba_id: string, phone_number_id: string, coexistence?: bool}  $data */
    public function handle(Shop $shop, array $data): WhatsAppAccount
    {
        $taken = WhatsAppAccount::withoutGlobalScopes()
            ->where('phone_number_id', $data['phone_number_id'])
            ->where('shop_id', '!=', $shop->id)
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['code' => __('channels.whatsapp.taken')]);
        }

        $coexistence = (bool) ($data['coexistence'] ?? false);

        try {
            $token = $this->client->exchangeCode($data['code']);
            $this->client->subscribeApp($data['waba_id'], $token);

            if (! $coexistence) {
                $this->client->register($data['phone_number_id'], $token, (string) random_int(100000, 999999));
            }

            $info = $this->client->phoneInfo($data['phone_number_id'], $token);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['code' => __('channels.whatsapp.failed')]);
        }

        return WhatsAppAccount::withoutGlobalScopes()->updateOrCreate(['shop_id' => $shop->id], [
            'waba_id' => $data['waba_id'],
            'phone_number_id' => $data['phone_number_id'],
            'access_token' => $token,
            'coexistence' => $coexistence,
        ] + $info);
    }
}
