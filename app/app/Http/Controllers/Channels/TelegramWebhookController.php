<?php

namespace App\Http\Controllers\Channels;

use App\Http\Controllers\Controller;
use App\Services\Channels\Telegram\TelegramBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Updates from Telegram for the platform bot. Checked by the secret token header. */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramBot $bot): JsonResponse
    {
        $secret = (string) config('services.telegram.webhook_secret');
        abort_if($secret === '' || ! hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 404);

        $bot->handle($request->json()->all());

        // Always 200, or Telegram keeps re-sending the same update.
        return response()->json(['ok' => true]);
    }
}
