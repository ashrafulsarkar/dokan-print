<?php

namespace App\Jobs;

use App\Services\Channels\WhatsApp\WhatsAppBot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

#[Tries(1)]
#[Timeout(180)]
class HandleWhatsAppWebhook implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, mixed>  $payload */
    public function __construct(public array $payload) {}

    public function handle(WhatsAppBot $bot): void
    {
        $bot->handle($this->payload);
    }
}
