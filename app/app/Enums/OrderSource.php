<?php

namespace App\Enums;

enum OrderSource: string
{
    case Web = 'web';
    case Counter = 'counter';
    case Telegram = 'telegram';
    case Whatsapp = 'whatsapp';
}
