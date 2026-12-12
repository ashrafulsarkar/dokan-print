<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Jobs\HandleWhatsAppWebhook;
use App\Services\Channels\WhatsApp\WhatsAppClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Meta's webhook for every connected shop number (one app, many WABAs). */
class WhatsAppWebhookController extends Controller
{
    /** Meta's one-time check when the webhook URL is saved in the app dashboard. */
    public function verify(Request $request): Response
    {
        $token = (string) config('services.whatsapp.verify_token');

        abort_unless(
            $request->query('hub_mode') === 'subscribe'
            && $token !== ''
            && hash_equals($token, (string) $request->query('hub_verify_token')),
            403,
        );

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request, WhatsAppClient $client): JsonResponse
    {
        abort_unless($client->validSignature($request->getContent(), $request->header('X-Hub-Signature-256')), 403);

        // Answer at once; downloading files can take a while.
        HandleWhatsAppWebhook::dispatch($request->json()->all());

        return response()->json(['ok' => true]);
    }
}
